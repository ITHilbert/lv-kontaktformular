<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use ITHilbert\Kontaktformular\Models\Kontaktformular;
use ITHilbert\Kontaktformular\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class LoeschfristTest extends TestCase
{
    private string $originalStoragePath;

    private string $tempStoragePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalStoragePath = $this->app->storagePath();
        $this->tempStoragePath = sys_get_temp_dir().'/kontaktformular-loeschfrist-'.uniqid('', true);
        File::makeDirectory($this->tempStoragePath.'/app/private/kontaktformular', 0755, true);
        $this->app->useStoragePath($this->tempStoragePath);
        config()->set('filesystems.disks.local.root', $this->tempStoragePath.'/app/private');
        Storage::forgetDisk('local');

        Schema::dropIfExists('kontaktformular');
        Schema::create('kontaktformular', function ($table) {
            $table->id();
            $table->integer('jahr');
            $table->integer('nummer');
            $table->string('url');
            $table->string('name');
            $table->string('email');
            $table->string('telefon')->nullable();
            $table->longText('nachricht');
            $table->boolean('datenverarbeitung')->default(false);
            $table->string('file_name')->nullable();
            $table->string('file_type')->nullable();
            $table->string('file_hash')->nullable();
            $table->string('file_size')->nullable();
            $table->timestamp('file_downloaded_at')->nullable();
            $table->timestamp('file_deleted_at')->nullable();
            $table->json('herkunft')->nullable();
            $table->timestamps();
        });

        $this->travelTo(Carbon::parse('2026-10-21 12:00:00'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        $this->app->useStoragePath($this->originalStoragePath);
        File::deleteDirectory($this->tempStoragePath);

        parent::tearDown();
    }

    private function anfrage(int $alterInTagen, ?string $hash = null, bool $dateiAnlegen = true): Kontaktformular
    {
        $anfrage = new Kontaktformular;
        $anfrage->fill([
            'url' => 'http://localhost',
            'name' => 'Test '.uniqid(),
            'email' => 'test@example.com',
            'nachricht' => 'Nachricht',
            'datenverarbeitung' => true,
            'file_hash' => $hash,
            'file_name' => $hash === null ? null : 'anhang.pdf',
        ]);
        $anfrage->created_at = now()->subDays($alterInTagen)->subMinute();
        $anfrage->updated_at = $anfrage->created_at;
        $anfrage->save();

        if ($hash !== null && $dateiAnlegen) {
            file_put_contents($this->dateiPfad($hash), 'zip-inhalt');
        }

        return $anfrage;
    }

    private function dateiPfad(string $hash): string
    {
        return Storage::disk((string) config('kontaktformular.disk', 'local'))->path('kontaktformular/'.$hash.'.zip');
    }

    // AK1
    public function test_config_hat_standardwerte_30_und_null(): void
    {
        $this->assertSame(30, (int) config('kontaktformular.dateien_loeschen_nach_tagen'));
        $this->assertNotNull(config('kontaktformular.dateien_loeschen_nach_tagen'));
        $this->assertTrue(config()->has('kontaktformular.anfragen_loeschen_nach_tagen'));
        $this->assertNull(config('kontaktformular.anfragen_loeschen_nach_tagen'));
    }

    // AK1
    public function test_ohne_einstellung_werden_anhaenge_aelter_als_30_tage_geloescht(): void
    {
        $alt = $this->anfrage(31, 'hash-alt');

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertFileDoesNotExist($this->dateiPfad('hash-alt'));
        $this->assertNotNull($alt->fresh()->file_deleted_at);
    }

    // AK1
    public function test_ohne_einstellung_bleiben_anhaenge_juenger_als_30_tage(): void
    {
        $jung = $this->anfrage(29, 'hash-jung');

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertFileExists($this->dateiPfad('hash-jung'));
        $this->assertNull($jung->fresh()->file_deleted_at);
    }

    // AK1
    public function test_ohne_einstellung_bleiben_alte_anfragen_erhalten(): void
    {
        $sehrAlt = $this->anfrage(1000, 'hash-sehr-alt');

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertDatabaseHas('kontaktformular', ['id' => $sehrAlt->id]);
    }

    // AK2
    public function test_loescht_anfragen_aelter_als_eingestellte_frist_samt_anhang(): void
    {
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 60);
        $alt = $this->anfrage(61, 'hash-alt');

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertDatabaseMissing('kontaktformular', ['id' => $alt->id]);
        $this->assertFileDoesNotExist($this->dateiPfad('hash-alt'));
    }

    // AK2
    public function test_juengere_anfragen_bleiben_unveraendert(): void
    {
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 60);
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', 90);
        $jung = $this->anfrage(59, 'hash-jung');
        $ohneAnhang = $this->anfrage(10);

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertDatabaseHas('kontaktformular', ['id' => $jung->id, 'file_deleted_at' => null]);
        $this->assertDatabaseHas('kontaktformular', ['id' => $ohneAnhang->id]);
        $this->assertFileExists($this->dateiPfad('hash-jung'));
    }

    // AK2
    public function test_loescht_alte_anfrage_ohne_anhang(): void
    {
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 60);
        $alt = $this->anfrage(90);

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertDatabaseMissing('kontaktformular', ['id' => $alt->id]);
    }

    // AK2
    public function test_loescht_auch_anfrage_deren_anhang_schon_geloescht_wurde(): void
    {
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 60);
        $alt = $this->anfrage(90, 'hash-schon-weg', false);
        $alt->file_deleted_at = now()->subDays(30);
        $alt->save();

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertDatabaseMissing('kontaktformular', ['id' => $alt->id]);
    }

    // AK3
    public function test_anhaenge_werden_nach_eigener_frist_geloescht_und_datensatz_bleibt(): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', 10);
        $alt = $this->anfrage(11, 'hash-alt');
        $jung = $this->anfrage(9, 'hash-jung');

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertFileDoesNotExist($this->dateiPfad('hash-alt'));
        $this->assertNotNull($alt->fresh()->file_deleted_at);
        $this->assertFileExists($this->dateiPfad('hash-jung'));
        $this->assertNull($jung->fresh()->file_deleted_at);
    }

    // AK3
    public function test_laengere_dateifrist_als_standard_haelt_anhaenge_laenger(): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', 90);
        $anfrage = $this->anfrage(45, 'hash-45');

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertFileExists($this->dateiPfad('hash-45'));
        $this->assertNull($anfrage->fresh()->file_deleted_at);
    }

    // AK4
    public function test_nennt_zahl_geloeschter_anhaenge_und_anfragen_und_endet_mit_0(): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', 10);
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 20);

        for ($i = 0; $i < 7; $i++) {
            $this->anfrage(15, 'hash-'.$i);
        }
        for ($i = 0; $i < 4; $i++) {
            $this->anfrage(25);
        }
        $this->anfrage(1);

        $this->artisan('kontaktformular:delete_old_files')
            ->expectsOutputToContain('Gelöschte Anhänge: 7')
            ->expectsOutputToContain('Gelöschte Anfragen: 4')
            ->assertExitCode(0);
    }

    // Randfall: Anhang-Datei fehlt bereits
    // AK3
    public function test_fehlende_anhang_datei_ist_kein_fehler_und_datensatz_wird_behandelt(): void
    {
        $anfrage = $this->anfrage(40, 'hash-fehlt', false);

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertNotNull($anfrage->fresh()->file_deleted_at);
    }

    // Randfall: Anhang-Datei fehlt bereits
    // AK2
    public function test_fehlende_anhang_datei_verhindert_loeschen_der_anfrage_nicht(): void
    {
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 60);
        $anfrage = $this->anfrage(90, 'hash-fehlt', false);

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertDatabaseMissing('kontaktformular', ['id' => $anfrage->id]);
    }

    // Randfall: Anfragenfrist kleiner als Dateifrist
    // AK2
    public function test_kuerzere_anfragenfrist_loescht_anfrage_samt_anhang_vor_der_dateifrist(): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', 30);
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 10);
        $anfrage = $this->anfrage(15, 'hash-kurz');

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertDatabaseMissing('kontaktformular', ['id' => $anfrage->id]);
        $this->assertFileDoesNotExist($this->dateiPfad('hash-kurz'));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function ungueltigeFristen(): array
    {
        return [
            'null' => [0],
            'negativ' => [-5],
            'text' => ['abc'],
            'kommazahl' => [1.5],
            'knapp ueber obergrenze' => [3651],
            'knapp ueber obergrenze als text' => ['3651'],
            'php_int_max' => [PHP_INT_MAX],
        ];
    }

    // Randfall: ungültige Dateifrist → nichts wird gelöscht
    // AK5
    #[DataProvider('ungueltigeFristen')]
    public function test_ungueltige_dateifrist_bricht_ab_und_loescht_nichts(mixed $wert): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', $wert);
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 60);
        $alt = $this->anfrage(500, 'hash-alt');
        $jung = $this->anfrage(1, 'hash-jung');

        $this->artisan('kontaktformular:delete_old_files')
            ->expectsOutputToContain('Ungültige Löschfrist')
            ->assertFailed();

        $this->assertDatabaseHas('kontaktformular', ['id' => $alt->id, 'file_deleted_at' => null]);
        $this->assertDatabaseHas('kontaktformular', ['id' => $jung->id, 'file_deleted_at' => null]);
        $this->assertFileExists($this->dateiPfad('hash-alt'));
        $this->assertFileExists($this->dateiPfad('hash-jung'));
    }

    // Randfall: ungültige Anfragenfrist → keine Anfrage gelöscht, Anhänge nach Dateifrist schon
    // AK5
    // AK6
    #[DataProvider('ungueltigeFristen')]
    public function test_ungueltige_anfragenfrist_loescht_keine_anfrage_aber_alte_anhaenge(mixed $wert): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', 30);
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', $wert);
        $alt = $this->anfrage(500, 'hash-alt');
        $jung = $this->anfrage(1, 'hash-jung');

        $this->artisan('kontaktformular:delete_old_files')
            ->expectsOutputToContain('Ungültige Löschfrist')
            ->assertFailed();

        $this->assertDatabaseHas('kontaktformular', ['id' => $alt->id]);
        $this->assertDatabaseHas('kontaktformular', ['id' => $jung->id, 'file_deleted_at' => null]);
        $this->assertNotNull($alt->fresh()->file_deleted_at);
        $this->assertFileDoesNotExist($this->dateiPfad('hash-alt'));
        $this->assertFileExists($this->dateiPfad('hash-jung'));
    }

    // Randfall: beide Fristen ungültig → wie bisher nichts gelöscht
    // AK6
    public function test_ungueltige_anfragen_und_dateifrist_loeschen_nichts(): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', PHP_INT_MAX);
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', PHP_INT_MAX);
        $alt = $this->anfrage(500, 'hash-alt');

        $this->artisan('kontaktformular:delete_old_files')
            ->expectsOutputToContain('Ungültige Löschfrist')
            ->assertFailed();

        $this->assertDatabaseHas('kontaktformular', ['id' => $alt->id, 'file_deleted_at' => null]);
        $this->assertFileExists($this->dateiPfad('hash-alt'));
    }

    // Grenzwert: 3650 ist gültig
    // AK5
    public function test_anfragenfrist_3650_ist_gueltig_und_loescht_nur_aeltere(): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', 3650);
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 3650);
        $aelter = $this->anfrage(3651);
        $juenger = $this->anfrage(3649);

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertDatabaseMissing('kontaktformular', ['id' => $aelter->id]);
        $this->assertDatabaseHas('kontaktformular', ['id' => $juenger->id]);
    }

    // Grenzwert: 3650 ist gültig
    // AK5
    public function test_dateifrist_3650_ist_gueltig_und_loescht_nur_aeltere_anhaenge(): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', 3650);
        $aelter = $this->anfrage(3651, 'hash-aelter');
        $juenger = $this->anfrage(3649, 'hash-juenger');

        $this->artisan('kontaktformular:delete_old_files')->assertSuccessful();

        $this->assertNotNull($aelter->fresh()->file_deleted_at);
        $this->assertFileDoesNotExist($this->dateiPfad('hash-aelter'));
        $this->assertNull($juenger->fresh()->file_deleted_at);
        $this->assertFileExists($this->dateiPfad('hash-juenger'));
    }

    // AK4, #3508 Punkt 13: Laden in Blöcken (lazyById) erfasst auch Bestände über einer Blockgröße
    public function test_mehr_als_ein_block_wird_vollstaendig_geloescht(): void
    {
        config()->set('kontaktformular.dateien_loeschen_nach_tagen', 10);
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 20);

        for ($i = 0; $i < 210; $i++) {
            $this->anfrage(15, 'block-'.$i);
        }
        for ($i = 0; $i < 205; $i++) {
            $this->anfrage(25);
        }

        $this->artisan('kontaktformular:delete_old_files')
            ->expectsOutputToContain('Gelöschte Anhänge: 210')
            ->expectsOutputToContain('Gelöschte Anfragen: 205')
            ->assertExitCode(0);

        $this->assertSame(210, Kontaktformular::whereNotNull('file_deleted_at')->count());
        $this->assertSame(210, Kontaktformular::count());
    }

    /** Ein Verzeichnis am Pfad der ZIP-Datei: `unlink` scheitert, auch wenn der Test als root läuft. */
    private function anfrageMitUnloeschbaremAnhang(int $alterInTagen, string $hash): Kontaktformular
    {
        $anfrage = $this->anfrage($alterInTagen, $hash, false);
        File::makeDirectory($this->dateiPfad($hash));

        return $anfrage;
    }

    /** @return array<string, array{bool}> */
    public static function diskMitUndOhneAusnahme(): array
    {
        return ['Disk liefert false' => [false], 'Disk wirft (throw)' => [true]];
    }

    // AK7
    #[DataProvider('diskMitUndOhneAusnahme')]
    public function test_nicht_loeschbarer_anhang_gilt_nicht_als_geloescht_und_der_rest_laeuft_weiter(bool $wirft): void
    {
        config()->set('filesystems.disks.local.throw', $wirft);
        Storage::forgetDisk('local');
        Log::spy();
        $fest = $this->anfrageMitUnloeschbaremAnhang(40, 'hash-fest');
        $normal = $this->anfrage(40, 'hash-normal');

        $this->artisan('kontaktformular:delete_old_files')
            ->expectsOutputToContain('Gelöschte Anhänge: 1')
            ->assertExitCode(1);

        $this->assertNull($fest->fresh()->file_deleted_at);
        $this->assertNotNull($normal->fresh()->file_deleted_at);
        $this->assertFileDoesNotExist($this->dateiPfad('hash-normal'));
        $this->assertEinFehlerImLog($fest, 'hash-fest');
    }

    // AK7
    #[DataProvider('diskMitUndOhneAusnahme')]
    public function test_nicht_loeschbarer_anhang_haelt_die_anfrage_und_der_rest_laeuft_weiter(bool $wirft): void
    {
        config()->set('filesystems.disks.local.throw', $wirft);
        Storage::forgetDisk('local');
        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', 60);
        Log::spy();
        $fest = $this->anfrageMitUnloeschbaremAnhang(90, 'hash-fest');
        $normal = $this->anfrage(90, 'hash-normal');

        $this->artisan('kontaktformular:delete_old_files')
            ->expectsOutputToContain('Gelöschte Anhänge: 1')
            ->expectsOutputToContain('Gelöschte Anfragen: 1')
            ->assertExitCode(1);

        $this->assertDatabaseHas('kontaktformular', ['id' => $fest->id, 'file_deleted_at' => null]);
        $this->assertDatabaseMissing('kontaktformular', ['id' => $normal->id]);
        // Beide Fristen treffen dieselbe Anfrage: trotzdem nur ein Eintrag.
        $this->assertEinFehlerImLog($fest, 'hash-fest');
    }

    /** @return array<string, array{string, ?int}> */
    public static function nichtBetretbareOrdner(): array
    {
        return [
            'Anhang-Ordner, nur Dateifrist' => ['app/private/kontaktformular', null],
            'Anhang-Ordner, mit Anfragenfrist' => ['app/private/kontaktformular', 35],
            'Ordner darüber' => ['app/private', null],
        ];
    }

    // AK7: Ohne Zugriffsrecht auf den Ordner sieht die vorhandene Datei für PHP aus wie eine fehlende.
    #[DataProvider('nichtBetretbareOrdner')]
    public function test_nicht_betretbarer_ordner_gilt_nicht_als_fehlende_datei(string $ordner, ?int $anfragenfrist): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root darf jeden Ordner betreten.');
        }

        config()->set('kontaktformular.anfragen_loeschen_nach_tagen', $anfragenfrist);
        $anfrage = $this->anfrage(40, 'hash-fest');
        chmod($this->tempStoragePath.'/'.$ordner, 0600);

        try {
            $this->artisan('kontaktformular:delete_old_files')
                ->expectsOutputToContain('Gelöschte Anhänge: 0')
                ->assertExitCode(1);
        } finally {
            chmod($this->tempStoragePath.'/'.$ordner, 0755);
        }

        $this->assertFileExists($this->dateiPfad('hash-fest'));
        $this->assertDatabaseHas('kontaktformular', ['id' => $anfrage->id, 'file_deleted_at' => null]);
    }

    // AK7
    public function test_naechster_lauf_versucht_es_erneut(): void
    {
        $anfrage = $this->anfrageMitUnloeschbaremAnhang(40, 'hash-fest');
        $this->artisan('kontaktformular:delete_old_files')->assertExitCode(1);

        File::deleteDirectory($this->dateiPfad('hash-fest'));
        file_put_contents($this->dateiPfad('hash-fest'), 'zip-inhalt');

        $this->artisan('kontaktformular:delete_old_files')->assertExitCode(0);

        $this->assertFileDoesNotExist($this->dateiPfad('hash-fest'));
        $this->assertNotNull($anfrage->fresh()->file_deleted_at);
    }

    private function assertEinFehlerImLog(Kontaktformular $anfrage, string $hash): void
    {
        Log::shouldHaveReceived('error')->once()->withArgs(
            static fn (string $meldung, array $kontext): bool => $kontext['anfrage_id'] === $anfrage->id
                && $kontext['pfad'] === 'kontaktformular/'.$hash.'.zip'
                && ! str_contains($meldung.json_encode($kontext), 'anhang.pdf'),
        );
    }
}
