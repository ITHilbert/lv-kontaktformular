<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use ITHilbert\Kontaktformular\Mail\Anfrage;
use ITHilbert\Kontaktformular\Tests\TestCase;

/**
 * #2898: kurze Nachricht nicht still verwerfen.
 * Spec: .project/specs/features/anfrage-website-feld.md AK7, AK9, AK16 (AK15 in tests/js/nachrichtPruefen.test.mjs).
 */
final class KurzeNachrichtTest extends TestCase
{
    private const FORMULAR = 'http://localhost/kontakt';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('kontaktformular.mailFrom', 'from@example.com');
        config()->set('kontaktformular.mailTo', 'to@example.com');
        config()->set('kontaktformular.subject', 'Test-Anfrage');
        config()->set('kontaktformular.mailBcc', null);
        config()->set('kontaktformular.fileDownloadUrl', 'http://localhost/kontaktformular/file/');
        config()->set('kontaktformular.herkunft_erfassen', false);

        Artisan::call('migrate', ['--force' => true]);
        Mail::fake();
    }

    /**
     * @param  array<string, mixed>  $ueberschreiben
     * @return array<string, mixed>
     */
    private function anfrage(array $ueberschreiben = []): array
    {
        return array_merge([
            'Name' => 'Erika Muster',
            'Email' => 'erika@example.com',
            'Nachricht' => 'Das ist eine valide Testnachricht mit genug Inhalt.',
            'datenverarbeitung' => '1',
            'site' => self::FORMULAR,
        ], $ueberschreiben);
    }

    // AK9: Kann-Angabe, kurze Nachricht wird gespeichert und gemeldet
    public function test_kurze_nachricht_bei_kann_angabe_wird_gespeichert_und_gemeldet(): void
    {
        config()->set('kontaktformular.nachricht_pflicht', false);

        foreach (['Hallo', 'ohneleerzeichenundlang', '  Hi  '] as $i => $nachricht) {
            $this->post(route('anfrage'), $this->anfrage(['Nachricht' => $nachricht]))
                ->assertRedirect(route('danke_formular'));

            $this->assertSame($i + 1, DB::table('kontaktformular')->count(), "nicht gespeichert: {$nachricht}");
            $this->assertSame(trim($nachricht), DB::table('kontaktformular')->orderByDesc('id')->value('nachricht'));
            $this->assertCount($i + 1, Mail::sent(Anfrage::class), "keine Mail: {$nachricht}");
        }
    }

    // AK9: Honeypot bleibt still, auch mit kurzer Nachricht und Kann-Angabe
    public function test_honeypot_bleibt_still_bei_kann_angabe(): void
    {
        config()->set('kontaktformular.nachricht_pflicht', false);

        $this->post(route('anfrage'), $this->anfrage(['Nachricht' => 'Hallo', 'fax' => '1']))
            ->assertRedirect(route('danke_bot_formular'));

        $this->assertDatabaseCount('kontaktformular', 0);
        Mail::assertNothingSent();
    }

    // AK7: Pflicht, zu kurz oder ohne Leerzeichen → Validierungsfehler am Feld
    public function test_zu_kurze_pflicht_nachricht_ergibt_validierungsfehler(): void
    {
        foreach ([true, null] as $pflicht) {
            config()->set('kontaktformular.nachricht_pflicht', $pflicht);

            foreach (['Hallo', 'ohneleerzeichenundlang', 'zu kurz'] as $nachricht) {
                $this->from(self::FORMULAR)
                    ->post(route('anfrage'), $this->anfrage(['Nachricht' => $nachricht]))
                    ->assertRedirect(self::FORMULAR)
                    ->assertSessionHasErrors(['Nachricht' => trans('kontaktformular::kontaktformular.nachricht_zu_kurz')]);
            }
        }

        $this->assertDatabaseCount('kontaktformular', 0);
        Mail::assertNothingSent();
    }

    // AK7: Pflicht, fehlend oder leer → Validierungsfehler statt Bot-Seite
    public function test_fehlende_pflicht_nachricht_ergibt_validierungsfehler(): void
    {
        config()->set('kontaktformular.nachricht_pflicht', true);

        $ohne = $this->anfrage();
        unset($ohne['Nachricht']);

        foreach ([$ohne, $this->anfrage(['Nachricht' => '']), $this->anfrage(['Nachricht' => '   '])] as $daten) {
            $this->from(self::FORMULAR)
                ->post(route('anfrage'), $daten)
                ->assertRedirect(self::FORMULAR)
                ->assertSessionHasErrors(['Nachricht' => trans('kontaktformular::kontaktformular.nachricht_pflicht')]);
        }

        $this->assertDatabaseCount('kontaktformular', 0);
        Mail::assertNothingSent();
    }

    // AK7: Gegenprobe gültige Pflicht-Nachricht, Honeypot bleibt still
    public function test_gueltige_pflicht_nachricht_und_honeypot_unveraendert(): void
    {
        config()->set('kontaktformular.nachricht_pflicht', true);

        $this->post(route('anfrage'), $this->anfrage())->assertRedirect(route('danke_formular'));
        $this->assertDatabaseCount('kontaktformular', 1);

        $this->post(route('anfrage'), $this->anfrage(['fax' => '1', 'Nachricht' => 'Hallo']))
            ->assertRedirect(route('danke_bot_formular'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('kontaktformular', 1);
    }

    // AK7: Meldungen in beiden Sprachen vorhanden
    public function test_meldungen_stehen_in_de_und_en(): void
    {
        foreach (['de', 'en'] as $sprache) {
            foreach (['nachricht_zu_kurz', 'nachricht_pflicht'] as $schluessel) {
                $text = trans('kontaktformular::kontaktformular.'.$schluessel, [], $sprache);
                $this->assertNotSame('kontaktformular::kontaktformular.'.$schluessel, $text, "{$sprache}.{$schluessel} fehlt");
            }
        }
    }

    // AK16: View reicht den Serverfehler an die Komponente
    public function test_show_view_uebergibt_fehler_nachricht(): void
    {
        $fehler = (new ViewErrorBag)->put('default', new MessageBag(['Nachricht' => ['Bitte "mehr" schreiben.']]));

        $html = view('kontaktformular::show', ['errors' => $fehler])->render();
        $this->assertStringContainsString('fehler-nachricht="'.e('Bitte "mehr" schreiben.').'"', $html);

        // Gegenprobe: ohne Fehler kein Attribut, auch ohne $errors
        $this->assertStringNotContainsString('fehler-nachricht', view('kontaktformular::show')->render());
    }

    // AK16: Komponente kennt die Prop und zeigt den Text unter dem Feld
    public function test_komponente_hat_prop_fehler_nachricht(): void
    {
        $vue = (string) file_get_contents(dirname(__DIR__, 2).'/src/Resources/Vue/kontaktformular.vue');

        $this->assertMatchesRegularExpression("/'fehlerNachricht':\s*\{\s*type:\s*String,\s*default:\s*''/", $vue);
        $this->assertMatchesRegularExpression('/v-if="fehlerNachricht"[^>]*class="invalid-feedback d-block"|class="invalid-feedback d-block"[^>]*v-if="fehlerNachricht"/', $vue);
    }
}
