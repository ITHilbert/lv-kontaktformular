<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use ITHilbert\Kontaktformular\Mail\Anfrage;
use ITHilbert\Kontaktformular\Models\Kontaktformular;
use ITHilbert\Kontaktformular\Tests\TestCase;

/**
 * Spec features/anfrage-speichern.md (#3508): Nummer erst beim Einfügen unter Sperre, `url` als `text`.
 */
final class AnfrageSpeichernTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('kontaktformular.mailFrom', 'from@example.com');
        config()->set('kontaktformular.mailTo', 'to@example.com');
        config()->set('kontaktformular.mailBcc', null);
        config()->set('kontaktformular.subject', 'Test-Anfrage');
        config()->set('kontaktformular.fileDownloadUrl', 'http://localhost/kontaktformular/file/');

        Artisan::call('migrate', ['--force' => true]);
    }

    private function neueAnfrage(): Kontaktformular
    {
        $kontakt = new Kontaktformular;
        $kontakt->url = 'http://localhost';
        $kontakt->name = 'Max Mustermann';
        $kontakt->email = 'max@example.com';
        $kontakt->nachricht = 'Eine Nachricht mit Inhalt.';
        $kontakt->datenverarbeitung = true;

        return $kontakt;
    }

    public function test_ak1_zwei_vor_dem_speichern_angelegte_anfragen_bekommen_verschiedene_nummern(): void
    {
        $erste = $this->neueAnfrage();
        $zweite = $this->neueAnfrage();

        $erste->save();
        $zweite->save();

        $this->assertSame(1, $erste->fresh()->nummer);
        $this->assertSame(2, $zweite->fresh()->nummer);
    }

    public function test_ak1_erste_anfrage_eines_neuen_jahres_bekommt_nummer_1(): void
    {
        $alt = $this->neueAnfrage();
        $alt->jahr = (int) date('Y') - 1;
        $alt->nummer = 57;
        $alt->save();

        $neu = $this->neueAnfrage();
        $neu->save();

        $this->assertSame(1, $neu->fresh()->nummer);
    }

    public function test_ak2_hoechste_nummer_wird_in_einer_transaktion_mit_sperre_gelesen(): void
    {
        $vorhanden = $this->neueAnfrage();
        $vorhanden->nummer = 4;
        $vorhanden->save();

        $abfragen = [];
        DB::listen(function (QueryExecuted $abfrage) use (&$abfragen): void {
            $abfragen[] = ['sql' => strtolower($abfrage->sql), 'ebene' => $abfrage->connection->transactionLevel()];
        });

        // SQLite lässt `FOR UPDATE` im SQL weg; die Grammatik merkt sich darum den Wert von `lock`.
        $grammatik = new class(DB::connection()) extends SQLiteGrammar
        {
            /** @var list<mixed> */
            public array $locks = [];

            protected function compileLock(Builder $query, $value): string
            {
                $this->locks[] = $value;

                return parent::compileLock($query, $value);
            }
        };
        DB::connection()->setQueryGrammar($grammatik);

        $neu = $this->neueAnfrage();
        $neu->save();

        $max = array_values(array_filter($abfragen, fn (array $a): bool => str_contains($a['sql'], 'max(')));
        $insert = array_values(array_filter($abfragen, fn (array $a): bool => str_starts_with($a['sql'], 'insert')));

        $this->assertCount(1, $max, 'genau eine Abfrage der höchsten Nummer');
        $this->assertGreaterThanOrEqual(1, $max[0]['ebene'], 'max(nummer) läuft in einer Transaktion');
        $this->assertGreaterThanOrEqual(1, $insert[0]['ebene'], 'das Einfügen läuft in derselben Transaktion');
        $this->assertContains(true, $grammatik->locks, 'max(nummer) wird mit lockForUpdate gelesen');
        $this->assertSame(5, $neu->fresh()->nummer);
    }

    public function test_ak3_ausdrueckliche_nummer_bleibt(): void
    {
        $kontakt = $this->neueAnfrage();
        $kontakt->nummer = 42;
        $kontakt->save();

        $this->assertSame(42, $kontakt->fresh()->nummer);
    }

    public function test_ak4_url_ist_nach_den_migrationen_eine_text_spalte(): void
    {
        $spalte = collect(Schema::getColumns('kontaktformular'))->firstWhere('name', 'url');

        $this->assertNotNull($spalte);
        $this->assertSame('text', strtolower((string) $spalte['type_name']));
    }

    public function test_ak4_anfrage_mit_2048_zeichen_langer_seitenadresse_wird_vollstaendig_gespeichert_und_verschickt(): void
    {
        Mail::fake();
        $basis = 'https://example.com/seite?utm_source=x&p=';
        $site = $basis.str_repeat('a', 2048 - strlen($basis));
        $this->assertSame(2048, strlen($site));

        $this->post(route('anfrage'), [
            'Name' => 'Max Mustermann',
            'Email' => 'max@example.com',
            'Nachricht' => 'Das ist eine valide Testnachricht mit genug Inhalt.',
            'datenverarbeitung' => '1',
            'site' => $site,
        ])->assertRedirect(route('danke_formular'));

        $this->assertSame($site, Kontaktformular::query()->sole()->url);
        Mail::assertSent(Anfrage::class, 1);
    }

    public function test_randfall_deadlock_wiederholung_vergibt_die_nummer_neu(): void
    {
        $vorhanden = $this->neueAnfrage();
        $vorhanden->nummer = 4;
        $vorhanden->save();

        // Erster INSERT scheitert mit Deadlock; nach dem Rollback speichert eine „parallele“ Anfrage die Nummer 5.
        $deadlockGeworfen = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$deadlockGeworfen): void {
            if (! $deadlockGeworfen && str_starts_with(strtolower($sql), 'insert')) {
                $deadlockGeworfen = true;

                throw new QueryException('testing', $sql, [], new \RuntimeException('Deadlock found when trying to get lock; try restarting transaction'));
            }
        });
        Event::listen(TransactionRolledBack::class, function (): void {
            DB::table('kontaktformular')->insert([
                'jahr' => (int) date('Y'), 'nummer' => 5, 'url' => 'x', 'name' => 'parallel',
                'email' => 'p@example.com', 'nachricht' => 'parallel', 'datenverarbeitung' => true,
            ]);
        });

        $neu = $this->neueAnfrage();
        $neu->save();

        $this->assertTrue($deadlockGeworfen, 'Vorbedingung: Deadlock beim ersten Versuch');
        $this->assertSame(6, $neu->fresh()->nummer, 'Wiederholung liest die höchste Nummer neu');
        $nummern = DB::table('kontaktformular')->pluck('nummer')->all();
        $this->assertSame(count($nummern), count(array_unique($nummern)), 'keine doppelte Nummer');
    }
}
