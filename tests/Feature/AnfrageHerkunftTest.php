<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Tests\Feature;

use Illuminate\Routing\Router;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use ITHilbert\Kontaktformular\Mail\Anfrage;
use ITHilbert\Kontaktformular\Models\Kontaktformular;
use ITHilbert\Kontaktformular\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class AnfrageHerkunftTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('kontaktformular.mailFrom', 'from@example.com');
        config()->set('kontaktformular.mailTo', 'to@example.com');
        config()->set('kontaktformular.subject', 'Test-Anfrage');
        config()->set('kontaktformular.mailBcc', null);
        config()->set('kontaktformular.fileDownloadUrl', 'http://localhost/kontaktformular/file/');

        // Tabelle kommt aus den Paket-Migrationen, nicht aus dem Test.
        Artisan::call('migrate', ['--force' => true]);

        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  Router  $router
     */
    protected function defineRoutes($router): void
    {
        $router->middleware('web')->group(function () use ($router): void {
            foreach (['/excel-programmierer', '/preise', '/startseite', '/über-uns', '/mit leerzeichen'] as $pfad) {
                $router->get($pfad, fn () => response()->json(['session' => request()->hasSession()]));
            }

            $router->get('/seite/{slug}', fn () => response()->json(['session' => request()->hasSession()]));

            $router->get('/login', fn () => response('login'))->name('login');
            $router->get('/intern', fn () => response()->json(['intern' => true]))->middleware('auth');
            $router->get('/begrenzt', fn () => response()->json(['begrenzt' => true]))->middleware('throttle:1,1');
        });

        $router->middleware('api')->get('/api-ohne-session', fn () => response()->json(['session' => request()->hasSession()]));
    }

    // ------------------------------------------------------------------
    // Hilfen
    // ------------------------------------------------------------------

    /**
     * @return array<string, string>
     */
    private function gueltigeAnfrage(): array
    {
        return [
            'Name' => 'Max Mustermann',
            'Email' => 'max@example.com',
            'Telefon' => '+49 1234 567890',
            'Nachricht' => 'Das ist eine valide Testnachricht mit genug Inhalt.',
            'datenverarbeitung' => '1',
            'site' => 'http://localhost',
        ];
    }

    /**
     * Beginnt eine neue, leere Session (Session-Treiber verwirft seinen Zustand).
     */
    private function neueSession(): void
    {
        $this->app->make('session')->forgetDrivers();
    }

    private function sessionTreiber(string $treiber): void
    {
        config()->set('session.driver', $treiber);
        $this->neueSession();
    }

    /**
     * Seitenaufruf über den Test-Client. Achtung: Der Client baut den Request mit `Request::create()`,
     * das HTML-Entities in der Query dekodiert (`&amp;` → `&`); ein echter Request tut das nicht.
     * Fälle mit `&amp;` in der Query darum über `phpKlickId()` bzw. `SiteAdresse` direkt prüfen.
     *
     * @param  array<string, string>  $header
     */
    private function besuche(string $url, array $header = []): TestResponse
    {
        return $this->get($url, $header);
    }

    /**
     * Schickt die Anfrage in der aktuellen Session und liefert die versendete Mail.
     *
     * @param  array<string, string>  $header
     */
    private function sendeAnfrage(array $header = [], string $query = '', ?string $site = null): Anfrage
    {
        $vorher = Mail::sent(Anfrage::class)->count();

        $daten = $this->gueltigeAnfrage();
        if ($site !== null) {
            $daten['site'] = $site;
        }

        $this->post(route('anfrage').$query, $daten, $header)
            ->assertRedirect(route('danke_formular'));

        $gesendet = Mail::sent(Anfrage::class);
        $this->assertCount($vorher + 1, $gesendet, 'Anfrage wurde nicht verschickt');

        return $gesendet->last();
    }

    /**
     * @return array{html: string, text: string}
     */
    private function inhalt(Anfrage $mail): array
    {
        return [
            'html' => $mail->render(),
            'text' => view('kontaktformular::mail.anfrage_plain', $mail->buildViewData())->render(),
        ];
    }

    /**
     * @return list<string>
     */
    private function zeilen(string $text): array
    {
        return array_values(array_map('rtrim', preg_split('/\R/', $text)));
    }

    /**
     * Wert hinter dem Präfix (z. B. "Herkunft:") im Text-Teil, null wenn die Zeile fehlt.
     */
    private function textWert(string $text, string $praefix): ?string
    {
        foreach ($this->zeilen($text) as $zeile) {
            if (str_starts_with($zeile, $praefix)) {
                return trim(substr($zeile, strlen($praefix)));
            }
        }

        return null;
    }

    /**
     * Wert von "Site:" im Text-Teil. HTML-Entitäten werden zurückgewandelt, damit der Test
     * nicht vorschreibt, ob die Plain-View "&" escaped (nicht Gegenstand von AK6/AK8).
     */
    private function siteText(string $text): ?string
    {
        $wert = $this->textWert($text, 'Site:');

        return $wert === null ? null : html_entity_decode($wert);
    }

    /**
     * Tabellenzeilen des HTML-Teils in Reihenfolge: Liste aus [Beschriftung, Wert].
     *
     * @return list<array{0: string, 1: string}>
     */
    private function htmlZeilen(string $html): array
    {
        preg_match_all('#<tr\b[^>]*>(.*?)</tr>#s', $html, $zeilen);

        $ergebnis = [];
        foreach ($zeilen[1] as $zeile) {
            preg_match_all('#<td\b[^>]*>(.*?)</td>#s', $zeile, $zellen);
            if (count($zellen[1]) >= 2) {
                $ergebnis[] = [
                    trim(html_entity_decode(strip_tags($zellen[1][0]))),
                    trim(html_entity_decode(strip_tags($zellen[1][1]))),
                ];
            }
        }

        return $ergebnis;
    }

    private function htmlWert(string $html, string $beschriftung): ?string
    {
        foreach ($this->htmlZeilen($html) as [$label, $wert]) {
            if ($label === $beschriftung) {
                return $wert;
            }
        }

        return null;
    }

    /**
     * Prüft Text- und HTML-Teil auf die vier Herkunftszeilen.
     */
    private function assertHerkunftZeilen(Anfrage $mail, string $herkunft, string $einstieg, string $referrer, string $klickId): void
    {
        $inhalt = $this->inhalt($mail);
        $erwartet = ['Herkunft:' => $herkunft, 'Einstieg:' => $einstieg, 'Referrer:' => $referrer, 'Klick-ID:' => $klickId];

        foreach ($erwartet as $label => $wert) {
            $this->assertSame($wert, $this->textWert($inhalt['text'], $label), "Text-Teil: {$label}");
            $this->assertSame($wert, $this->htmlWert($inhalt['html'], $label), "HTML-Teil: {$label}");
        }
    }

    private function herkunftSpalteVorhanden(): void
    {
        $this->assertTrue(Schema::hasColumn('kontaktformular', 'herkunft'), 'Spalte herkunft fehlt');
    }

    private function herkunftRoh(): ?string
    {
        $this->herkunftSpalteVorhanden();
        $wert = DB::table('kontaktformular')->orderByDesc('id')->value('herkunft');

        return $wert === null ? null : (string) $wert;
    }

    /**
     * Alle nicht leeren Werte des JSON der Spalte (flach).
     *
     * @return list<string>
     */
    private function herkunftWerte(): array
    {
        $roh = $this->herkunftRoh();
        $this->assertNotNull($roh, 'herkunft ist null');
        $daten = json_decode($roh, true);
        $this->assertIsArray($daten, 'herkunft ist kein JSON-Objekt/-Array');

        $werte = [];
        array_walk_recursive($daten, function ($wert) use (&$werte): void {
            if ($wert !== null && $wert !== '') {
                $werte[] = (string) $wert;
            }
        });

        return $werte;
    }

    // ------------------------------------------------------------------
    // Abnahme-Szenarien (Dashboard-Task)
    // ------------------------------------------------------------------

    // AK1, AK2, AK4, AK5
    public function test_szenario_a_gclid_ueber_zweite_seite_bis_zum_formular_ergibt_google_ads(): void
    {
        $this->besuche('/excel-programmierer?gclid=x', ['Referer' => 'https://google.com/'])->assertOk();
        $this->besuche('/preise')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertSame('google_ads', $this->textWert($this->inhalt($mail)['text'], 'Herkunft:'));
        $this->assertHerkunftZeilen($mail, 'google_ads', '/excel-programmierer', 'google.com', 'gclid');
    }

    // AK5
    public function test_szenario_b_ohne_parameter_mit_referrer_ergibt_organisch_sonstige(): void
    {
        $this->besuche('/startseite', ['Referer' => 'https://duckduckgo.com/?q=excel'])->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertSame('organisch/sonstige', $this->textWert($this->inhalt($mail)['text'], 'Herkunft:'));
    }

    // AK5
    public function test_szenario_c_ohne_parameter_und_ohne_referrer_ergibt_direkt(): void
    {
        $this->besuche('/startseite')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertSame('direkt', $this->textWert($this->inhalt($mail)['text'], 'Herkunft:'));
    }

    // ------------------------------------------------------------------
    // AK1 — Erfassen beim ersten Request
    // ------------------------------------------------------------------

    // AK1
    public function test_erster_request_speichert_alle_sieben_parameter_einstieg_und_referrer_host(): void
    {
        $url = '/excel-programmierer?gclid=G-1&gbraid=B-2&wbraid=W-3&utm_source=quelle-4&utm_medium=medium-5&utm_campaign=kampagne-6&utm_term=begriff-7';

        // Aufbau greift: Route ist erreichbar und hat eine Session
        $this->besuche($url, ['Referer' => 'https://google.com/search?q=geheim'])
            ->assertOk()
            ->assertJson(['session' => true]);

        $this->sendeAnfrage();

        $this->assertEqualsCanonicalizing(
            ['G-1', 'B-2', 'W-3', 'quelle-4', 'medium-5', 'kampagne-6', 'begriff-7', '/excel-programmierer', 'google.com'],
            $this->herkunftWerte()
        );
    }

    // AK1
    public function test_nur_vorhandene_parameter_werden_gespeichert(): void
    {
        $this->besuche('/excel-programmierer?gclid=NUR-DIE-EINE')->assertOk();

        $this->sendeAnfrage();

        $this->assertEqualsCanonicalizing(['NUR-DIE-EINE', '/excel-programmierer'], $this->herkunftWerte());
    }

    // AK1
    public function test_einstieg_ist_der_pfad_ohne_query(): void
    {
        $this->besuche('/excel-programmierer?utm_source=x&foo=bar')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertSame('/excel-programmierer', $this->textWert($this->inhalt($mail)['text'], 'Einstieg:'));
        foreach ($this->herkunftWerte() as $wert) {
            $this->assertStringNotContainsString('?', $wert);
            $this->assertStringNotContainsString('foo', $wert);
        }
    }

    // AK1
    public function test_vom_referer_wird_nur_der_host_gespeichert(): void
    {
        $this->besuche('/excel-programmierer', ['Referer' => 'https://google.com/search?q=geheim#anker'])->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertSame('google.com', $this->textWert($this->inhalt($mail)['text'], 'Referrer:'));
        $werte = $this->herkunftWerte();
        $this->assertContains('google.com', $werte);
        foreach ($werte as $wert) {
            $this->assertStringNotContainsString('geheim', $wert);
            $this->assertStringNotContainsString('search', $wert);
            $this->assertStringNotContainsString('https', $wert);
        }
    }

    // ------------------------------------------------------------------
    // AK1 — Regression: Middleware-Reihenfolge (abgebrochene Requests)
    // ------------------------------------------------------------------

    // AK1 (Regression: Middleware-Reihenfolge)
    public function test_request_den_auth_mit_redirect_abbricht_erfasst_trotzdem_die_herkunft(): void
    {
        // Gegenprobe: dieselbe Folge ohne den ersten Request (frische Session) ergibt google_ads
        $this->besuche('/startseite?gclid=x')->assertOk();
        $this->assertHerkunftZeilen($this->sendeAnfrage(), 'google_ads', '/startseite', '-', 'gclid');

        $this->neueSession();

        // Aufbau greift: die Route bricht per Redirect auf den Login ab
        $this->besuche('/intern?utm_campaign=erst', ['Referer' => 'https://duckduckgo.com/'])
            ->assertRedirect(route('login'));
        $this->besuche('/startseite?gclid=x')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'organisch/sonstige', '/intern', 'duckduckgo.com', '-');
        $this->assertEqualsCanonicalizing(['erst', '/intern', 'duckduckgo.com'], $this->herkunftWerte());
    }

    // AK1 (Regression: Middleware-Reihenfolge)
    public function test_request_den_throttle_mit_429_abweist_erfasst_trotzdem_die_herkunft(): void
    {
        // Limit mit einer anderen Session ausschöpfen
        $this->besuche('/begrenzt')->assertOk();
        $this->neueSession();

        // Aufbau greift: der erste Request der frischen Session wird abgewiesen
        $this->besuche('/begrenzt?utm_campaign=erst', ['Referer' => 'https://duckduckgo.com/'])
            ->assertStatus(429);
        $this->besuche('/startseite?gclid=x')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'organisch/sonstige', '/begrenzt', 'duckduckgo.com', '-');
        $this->assertEqualsCanonicalizing(['erst', '/begrenzt', 'duckduckgo.com'], $this->herkunftWerte());

        // Gegenprobe: dieselbe Folge ohne den abgewiesenen ersten Request ergibt google_ads
        $this->neueSession();
        $this->besuche('/startseite?gclid=x')->assertOk();
        $this->assertHerkunftZeilen($this->sendeAnfrage(), 'google_ads', '/startseite', '-', 'gclid');
    }

    // ------------------------------------------------------------------
    // AK2 — First Touch
    // ------------------------------------------------------------------

    // AK2
    public function test_spaetere_requests_mit_anderen_parametern_und_referrer_aendern_nichts(): void
    {
        $this->besuche('/excel-programmierer?gclid=ERSTE&utm_source=google', ['Referer' => 'https://google.com/'])->assertOk();
        $this->besuche('/preise?gbraid=ZWEITE&utm_campaign=neu&utm_medium=cpc', ['Referer' => 'https://bing.com/'])->assertOk();

        $mail = $this->sendeAnfrage(['Referer' => 'https://yahoo.com/'], '?wbraid=DRITTE');

        // Gegenprobe: Session greift, erste Werte sind da
        $this->assertContains('ERSTE', $this->herkunftWerte());

        $this->assertEqualsCanonicalizing(['ERSTE', 'google', '/excel-programmierer', 'google.com'], $this->herkunftWerte());
        $this->assertHerkunftZeilen($mail, 'google_ads', '/excel-programmierer', 'google.com', 'gclid');
    }

    // AK2
    public function test_gespeicherte_direkt_herkunft_wird_von_spaeterem_gclid_nicht_ueberschrieben(): void
    {
        // Gegenprobe: dieselbe Folge nur mit dem gclid-Request in frischer Session ergibt google_ads
        $this->besuche('/preise?gclid=SPAET')->assertOk();
        $gegenprobe = $this->sendeAnfrage();
        $this->assertSame('google_ads', $this->textWert($this->inhalt($gegenprobe)['text'], 'Herkunft:'));

        $this->neueSession();
        $this->besuche('/startseite')->assertOk();
        $this->besuche('/preise?gclid=SPAET', ['Referer' => 'https://google.com/'])->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'direkt', '/startseite', '-', '-');
        $this->assertNotContains('SPAET', $this->herkunftWerte());
    }

    // ------------------------------------------------------------------
    // AK3 — Speichern mit der Anfrage
    // ------------------------------------------------------------------

    // AK3
    public function test_migration_legt_nullable_json_spalte_herkunft_an(): void
    {
        $this->herkunftSpalteVorhanden();

        $spalte = collect(Schema::getColumns('kontaktformular'))->firstWhere('name', 'herkunft');
        $this->assertNotNull($spalte);
        $this->assertTrue($spalte['nullable']);
    }

    // AK3
    public function test_gueltige_anfrage_speichert_herkunft_der_session_als_json(): void
    {
        $this->besuche('/excel-programmierer?gclid=TESTGCLID123&utm_source=google')->assertOk();

        $this->sendeAnfrage();

        $this->assertDatabaseCount('kontaktformular', 1);
        $werte = $this->herkunftWerte();
        $this->assertContains('TESTGCLID123', $werte);
        $this->assertContains('google', $werte);
    }

    // AK3
    public function test_ohne_gespeicherte_herkunft_bleibt_spalte_null_und_anfrage_wird_gespeichert_und_verschickt(): void
    {
        // Keine Herkunft in der Session: Treiber "cookie" speichert nichts (Randfall 9)
        $this->sessionTreiber('cookie');
        $this->besuche('/excel-programmierer?gclid=NICHT-GESPEICHERT')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertDatabaseCount('kontaktformular', 1);
        $this->assertDatabaseHas('kontaktformular', ['email' => 'max@example.com']);
        $this->assertNull($this->herkunftRoh());
        $this->assertCount(1, Mail::sent(Anfrage::class));
        $this->assertNotSame('', $mail->render());
    }

    // ------------------------------------------------------------------
    // AK4 — Zeilen in der Mail
    // ------------------------------------------------------------------

    // AK4
    public function test_html_und_text_teil_enthalten_die_vier_zeilen(): void
    {
        $this->besuche('/excel-programmierer?gclid=abc', ['Referer' => 'https://google.com/'])->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'google_ads', '/excel-programmierer', 'google.com', 'gclid');
    }

    // AK4
    public function test_zeilen_stehen_direkt_nach_site_im_text_teil_in_fester_reihenfolge(): void
    {
        $this->besuche('/excel-programmierer?gclid=abc', ['Referer' => 'https://google.com/'])->assertOk();
        $text = $this->inhalt($this->sendeAnfrage())['text'];

        $zeilen = $this->zeilen($text);
        $index = null;
        foreach ($zeilen as $i => $zeile) {
            if (str_starts_with($zeile, 'Site:')) {
                $index = $i;
            }
        }
        $this->assertNotNull($index, 'Zeile Site: fehlt');

        $this->assertStringStartsWith('Herkunft:', $zeilen[$index + 1] ?? '');
        $this->assertStringStartsWith('Einstieg:', $zeilen[$index + 2] ?? '');
        $this->assertStringStartsWith('Referrer:', $zeilen[$index + 3] ?? '');
        $this->assertStringStartsWith('Klick-ID:', $zeilen[$index + 4] ?? '');
    }

    // AK4
    public function test_zeilen_stehen_direkt_nach_site_im_html_teil_als_tabellenzeilen(): void
    {
        $this->besuche('/excel-programmierer?gclid=abc', ['Referer' => 'https://google.com/'])->assertOk();
        $html = $this->inhalt($this->sendeAnfrage())['html'];

        $labels = array_column($this->htmlZeilen($html), 0);
        $index = array_search('Site:', $labels, true);
        $this->assertNotFalse($index, 'Tabellenzeile Site: fehlt');

        $this->assertSame(
            ['Herkunft:', 'Einstieg:', 'Referrer:', 'Klick-ID:'],
            array_slice($labels, $index + 1, 4)
        );
    }

    // AK4
    public function test_fehlender_einstieg_und_referrer_zeigen_einen_strich(): void
    {
        // Alter Datensatz ohne Herkunft
        $kontakt = new Kontaktformular([
            'url' => 'http://localhost',
            'name' => 'Alt Kunde',
            'email' => 'alt@example.com',
            'nachricht' => 'Eine alte Anfrage mit Text.',
            'datenverarbeitung' => true,
        ]);
        $kontakt->save();

        // Gegenprobe: dieselbe Mail mit Herkunft zeigt echte Werte (Session-Aufbau)
        $this->besuche('/excel-programmierer?gclid=abc', ['Referer' => 'https://google.com/'])->assertOk();
        $mitHerkunft = $this->sendeAnfrage();
        $this->assertSame('/excel-programmierer', $this->textWert($this->inhalt($mitHerkunft)['text'], 'Einstieg:'));

        $this->assertHerkunftZeilen(new Anfrage($kontakt->fresh()), 'direkt', '-', '-', '-');
    }

    // ------------------------------------------------------------------
    // AK5 — Einordnung
    // ------------------------------------------------------------------

    // AK5, AK6
    public function test_jede_klick_id_ergibt_google_ads_auch_mit_referrer(): void
    {
        foreach (['gclid', 'gbraid', 'wbraid'] as $name) {
            $this->neueSession();
            $this->besuche("/startseite?{$name}=wert", ['Referer' => 'https://bing.com/'])->assertOk();

            $mail = $this->sendeAnfrage();

            $this->assertHerkunftZeilen($mail, 'google_ads', '/startseite', 'bing.com', $name);
        }
    }

    // AK5
    public function test_utm_google_cpc_ergibt_google_ads(): void
    {
        $this->besuche('/startseite?utm_source=google&utm_medium=cpc', ['Referer' => 'https://bing.com/'])->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'google_ads', '/startseite', 'bing.com', '-');
    }

    // AK5
    public function test_utm_source_google_allein_oder_cpc_allein_ist_kein_google_ads(): void
    {
        // Gegenprobe: beide zusammen ergeben google_ads
        $this->besuche('/startseite?utm_source=google&utm_medium=cpc')->assertOk();
        $this->assertSame('google_ads', $this->textWert($this->inhalt($this->sendeAnfrage())['text'], 'Herkunft:'));

        foreach (['utm_source=google', 'utm_medium=cpc', 'utm_source=google&utm_medium=email', 'utm_source=bing&utm_medium=cpc'] as $query) {
            $this->neueSession();
            $this->besuche('/startseite?'.$query)->assertOk();

            $this->assertSame('direkt', $this->textWert($this->inhalt($this->sendeAnfrage())['text'], 'Herkunft:'), $query);
        }
    }

    // AK5
    public function test_referrer_ohne_klick_id_ergibt_organisch_sonstige(): void
    {
        $this->besuche('/startseite', ['Referer' => 'https://duckduckgo.com/'])->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'organisch/sonstige', '/startseite', 'duckduckgo.com', '-');
    }

    // AK5
    public function test_ohne_klick_id_und_ohne_referrer_ergibt_direkt(): void
    {
        $this->besuche('/startseite?utm_campaign=sommer')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'direkt', '/startseite', '-', '-');
    }

    // ------------------------------------------------------------------
    // AK6 — Klick-ID ohne Wert
    // ------------------------------------------------------------------

    // AK6
    public function test_klick_id_nennt_nur_den_namen(): void
    {
        $this->besuche('/startseite?wbraid=TESTWB999')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertSame('wbraid', $this->textWert($this->inhalt($mail)['text'], 'Klick-ID:'));
    }

    // AK6
    public function test_ohne_klick_id_steht_ein_strich(): void
    {
        $this->besuche('/startseite?utm_source=google&utm_medium=cpc')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'google_ads', '/startseite', '-', '-');
    }

    // AK6
    public function test_wert_der_klick_id_steht_nie_im_html_oder_text_teil(): void
    {
        $this->besuche('/excel-programmierer?gclid=TESTGCLID123&gbraid=TESTGBRAID456&wbraid=TESTWBRAID789')->assertOk();

        $mail = $this->sendeAnfrage();
        $inhalt = $this->inhalt($mail);

        // Gegenprobe: Wert wurde erfasst und die Klick-ID-Zeile wird gerendert
        $this->assertContains('TESTGCLID123', $this->herkunftWerte());
        $this->assertSame('gclid', $this->textWert($inhalt['text'], 'Klick-ID:'));

        foreach (['TESTGCLID123', 'TESTGBRAID456', 'TESTWBRAID789'] as $wert) {
            $this->assertStringNotContainsString($wert, $inhalt['html']);
            $this->assertStringNotContainsString($wert, $inhalt['text']);
        }
    }

    // ------------------------------------------------------------------
    // AK7 — Kein neuer Cookie
    // ------------------------------------------------------------------

    /**
     * @return list<string>
     */
    private function cookieNamen(TestResponse $response): array
    {
        $namen = array_map(static fn ($cookie): string => $cookie->getName(), $response->headers->getCookies());
        sort($namen);

        return $namen;
    }

    // AK7
    public function test_parameter_fuegen_der_response_keine_cookies_hinzu(): void
    {
        $verzeichnis = storage_path('framework/sessions');
        if (! is_dir($verzeichnis)) {
            mkdir($verzeichnis, 0777, true);
        }
        config()->set('session.files', $verzeichnis);
        $this->sessionTreiber('file');

        $ohne = $this->cookieNamen($this->besuche('/excel-programmierer')->assertOk());

        // Gegenprobe: ohne Parameter wird überhaupt ein Session-Cookie gesetzt
        $this->assertContains(config('session.cookie'), $ohne);

        $this->neueSession();
        $mit = $this->cookieNamen($this->besuche('/excel-programmierer?gclid=abc&utm_source=google')->assertOk());

        $this->assertSame($ohne, $mit);
    }

    /**
     * @return list<string>
     */
    private function srcDateienMit(string $suchbegriff): array
    {
        $treffer = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $datei) {
            if ($datei->isFile() && str_contains((string) file_get_contents($datei->getPathname()), $suchbegriff)) {
                $treffer[] = $datei->getPathname();
            }
        }

        return $treffer;
    }

    // AK7
    public function test_paket_nutzt_weder_local_storage_noch_session_storage(): void
    {
        // Gegenprobe: die Suche findet Dateien
        $this->assertNotEmpty($this->srcDateienMit('Kontaktformular'));

        $this->assertSame([], $this->srcDateienMit('localStorage'));
        $this->assertSame([], $this->srcDateienMit('sessionStorage'));
    }

    // ------------------------------------------------------------------
    // AK8 — Bestehende Zeilen unverändert
    // ------------------------------------------------------------------

    // AK8
    public function test_nummer_datum_und_site_im_text_teil_bleiben_unveraendert(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 26, 12, 0, 0));
        $this->besuche('/excel-programmierer?gclid=abc', ['Referer' => 'https://google.com/'])->assertOk();

        $text = $this->inhalt($this->sendeAnfrage())['text'];

        // Gegenprobe: die neuen Zeilen sind vorhanden (Aufbau greift)
        $this->assertSame('google_ads', $this->textWert($text, 'Herkunft:'));

        $zeilen = $this->zeilen($text);
        $erwartet = [
            'Kontaktformular',
            'Nummer: 1',
            'Name: Max Mustermann',
            'E-Mail: max@example.com',
            'Telefon: +49 1234 567890',
            'Mitteilung: Das ist eine valide Testnachricht mit genug Inhalt.',
            'Datenverarbeitung: ja',
            'Datum: 2026-10-26 12:00:00',
            'Site: http://localhost',
        ];
        $this->assertSame($erwartet, array_slice($zeilen, 0, count($erwartet)));
    }

    // ------------------------------------------------------------------
    // AK1 — Einstieg URL-dekodiert
    // ------------------------------------------------------------------

    // AK1
    public function test_einstieg_mit_umlaut_wird_dekodiert_gespeichert(): void
    {
        // Aufbau greift: die kodierte Adresse erreicht die Route mit Session
        $this->besuche('/%C3%BCber-uns')->assertOk()->assertJson(['session' => true]);

        $this->sendeAnfrage();

        $werte = $this->herkunftWerte();
        $this->assertContains('/über-uns', $werte);
        $this->assertNotContains('/%C3%BCber-uns', $werte);
        $this->assertStringNotContainsString('%C3', (string) $this->herkunftRoh());
    }

    // AK1
    public function test_einstieg_mit_umlaut_wird_in_der_mail_dekodiert_angezeigt(): void
    {
        $this->besuche('/%C3%BCber-uns?utm_source=x')->assertOk();

        $mail = $this->sendeAnfrage();
        $inhalt = $this->inhalt($mail);

        $this->assertSame('/über-uns', $this->textWert($inhalt['text'], 'Einstieg:'));
        $this->assertSame('/über-uns', $this->htmlWert($inhalt['html'], 'Einstieg:'));
        $this->assertStringNotContainsString('%C3%BC', $inhalt['text']);
        $this->assertStringNotContainsString('%C3%BC', $inhalt['html']);
    }

    // AK1
    public function test_einstieg_mit_prozent_kodiertem_leerzeichen_wird_dekodiert(): void
    {
        $this->besuche('/mit%20leerzeichen?gclid=abc')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertContains('/mit leerzeichen', $this->herkunftWerte());
        $this->assertNotContains('/mit%20leerzeichen', $this->herkunftWerte());
        $this->assertHerkunftZeilen($mail, 'google_ads', '/mit leerzeichen', '-', 'gclid');
    }

    // AK1 (Gegenprobe: Pfad ohne Kodierung bleibt unverändert, Query bleibt draußen)
    public function test_einstieg_ohne_kodierung_bleibt_unveraendert_und_ohne_query(): void
    {
        $this->besuche('/excel-programmierer?x=%C3%BC')->assertOk();

        $this->sendeAnfrage();

        $this->assertEqualsCanonicalizing(['/excel-programmierer'], $this->herkunftWerte());
    }

    // ------------------------------------------------------------------
    // AK6 / AK8 — Klick-ID nie in Site:, übrige URL unverändert
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function siteMitKlickId(): array
    {
        $b = 'https://example.com/excel-programmierer';

        return [
            'gclid mit utm und x' => [$b.'?gclid=GEHEIM1&utm_source=google&x=1', $b.'?utm_source=google&x=1'],
            'gbraid' => [$b.'?gbraid=GEHEIM1&utm_source=google&x=1', $b.'?utm_source=google&x=1'],
            'wbraid' => [$b.'?wbraid=GEHEIM1&utm_source=google&x=1', $b.'?utm_source=google&x=1'],
            'alle drei zugleich' => [$b.'?gclid=GEHEIM1&gbraid=GEHEIM1&wbraid=GEHEIM1&utm_source=google', $b.'?utm_source=google'],
            'Klick-ID als einziger Parameter' => [$b.'?gclid=GEHEIM1', $b],
            'Klick-ID in der Mitte' => [$b.'?a=1&gclid=GEHEIM1&b=2', $b.'?a=1&b=2'],
            'Klick-ID am Ende' => [$b.'?x=1&gclid=GEHEIM1', $b.'?x=1'],
            'mit Fragment' => [$b.'?gclid=GEHEIM1&x=1#anker', $b.'?x=1#anker'],
            'einziger Parameter mit Fragment' => [$b.'?gclid=GEHEIM1#anker', $b.'#anker'],
            'ähnlich benannter Parameter bleibt' => [$b.'?gclidx=bleibt&gclid=GEHEIM1&xgbraid=auch', $b.'?gclidx=bleibt&xgbraid=auch'],
            'kodierte Werte bleiben unverändert' => [$b.'?q=a%20b%C3%BC&gclid=GEHEIM1&utm_term=x+y', $b.'?q=a%20b%C3%BC&utm_term=x+y'],
            'nur Host mit Klick-ID' => ['https://example.com?gclid=GEHEIM1&x=1', 'https://example.com?x=1'],
            'http mit Port' => ['http://example.com:8080/a/b?utm_medium=cpc&wbraid=GEHEIM1', 'http://example.com:8080/a/b?utm_medium=cpc'],
        ];
    }

    // AK6, AK8
    #[DataProvider('siteMitKlickId')]
    public function test_klick_id_wird_aus_site_entfernt_alles_uebrige_bleibt(string $eingabe, string $erwartet): void
    {
        // Gegenprobe: Der Aufbau greift — die Klick-ID steht im Request, ist in der Herkunft erfasst
        // und im übermittelten Wert vorhanden; die Mail nennt nur den Namen.
        $this->assertStringContainsString('GEHEIM1', $eingabe);
        $this->besuche('/excel-programmierer?gclid=GEHEIM1&utm_source=google')->assertOk();

        $mail = $this->sendeAnfrage(site: $eingabe);
        $inhalt = $this->inhalt($mail);

        $this->assertContains('GEHEIM1', $this->herkunftWerte());
        $this->assertSame('gclid', $this->textWert($inhalt['text'], 'Klick-ID:'));
        $this->assertSame('google_ads', $this->textWert($inhalt['text'], 'Herkunft:'));

        $this->assertSame($erwartet, DB::table('kontaktformular')->orderByDesc('id')->value('url'));
        $this->assertSame($erwartet, $this->siteText($inhalt['text']));
        $this->assertSame($erwartet, $this->htmlWert($inhalt['html'], 'Site:'));
        $this->assertStringNotContainsString('GEHEIM1', $inhalt['text']);
        $this->assertStringNotContainsString('GEHEIM1', $inhalt['html']);
        $this->assertStringNotContainsString('GEHEIM1', (string) DB::table('kontaktformular')->orderByDesc('id')->value('url'));
    }

    // AK6 (Gegenprobe-Test: ohne Klick-ID in der Site bleibt der Wert, mit utm_* in der Mail)
    public function test_klick_id_in_site_ohne_herkunft_in_session_wird_trotzdem_entfernt(): void
    {
        $this->sessionTreiber('cookie');
        $this->besuche('/excel-programmierer')->assertOk();

        $mail = $this->sendeAnfrage(site: 'https://example.com/a?gclid=GEHEIM1&utm_source=google');
        $inhalt = $this->inhalt($mail);

        $this->assertNull($this->herkunftRoh());
        $this->assertSame('https://example.com/a?utm_source=google', $this->siteText($inhalt['text']));
        $this->assertStringNotContainsString('GEHEIM1', $inhalt['html']);
        $this->assertStringNotContainsString('GEHEIM1', $inhalt['text']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function siteOhneKlickId(): array
    {
        return [
            'Standard' => ['http://localhost'],
            'utm und weitere Parameter' => ['https://example.com/a?utm_source=google&utm_medium=cpc&b=2&a=1'],
            'Reihenfolge umgekehrt' => ['https://example.com/a?z=1&utm_campaign=k&a=2'],
            'mit Fragment' => ['https://example.com/a?z=1&a=2#frag'],
            'kodierte Zeichen' => ['https://example.com/%C3%BCber?q=a%20b&utm_term=x+y'],
            'ohne Query' => ['https://example.com/seite'],
            'ähnlich benannte Parameter' => ['https://example.com/a?gclidx=1&xgclid=2&gbraidd=3'],
        ];
    }

    // AK8
    #[DataProvider('siteOhneKlickId')]
    public function test_site_ohne_klick_id_bleibt_exakt_der_uebermittelte_wert(string $site): void
    {
        $this->besuche('/startseite?utm_source=google')->assertOk();

        $mail = $this->sendeAnfrage(site: $site);
        $inhalt = $this->inhalt($mail);

        // Gegenprobe: Aufbau greift, die Anfrage wurde mit eigener Site gespeichert
        $this->assertDatabaseHas('kontaktformular', ['email' => 'max@example.com']);

        $this->assertSame($site, DB::table('kontaktformular')->orderByDesc('id')->value('url'));
        $this->assertSame($site, $this->siteText($inhalt['text']));
        $this->assertSame($site, $this->htmlWert($inhalt['html'], 'Site:'));
    }

    // AK8 (Nummer, Datum und Format bleiben auch bei entfernter Klick-ID unverändert)
    public function test_nummer_datum_und_site_format_bleiben_bei_entfernter_klick_id_unveraendert(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 26, 12, 0, 0));
        $this->besuche('/excel-programmierer?gclid=GEHEIM1')->assertOk();

        $text = $this->inhalt($this->sendeAnfrage(site: 'https://example.com/a?gclid=GEHEIM1&x=1'))['text'];

        $zeilen = array_map('html_entity_decode', $this->zeilen($text));
        $erwartet = [
            'Kontaktformular',
            'Nummer: 1',
            'Name: Max Mustermann',
            'E-Mail: max@example.com',
            'Telefon: +49 1234 567890',
            'Mitteilung: Das ist eine valide Testnachricht mit genug Inhalt.',
            'Datenverarbeitung: ja',
            'Datum: 2026-10-26 12:00:00',
            'Site: https://example.com/a?x=1',
        ];
        $this->assertSame($erwartet, array_slice($zeilen, 0, count($erwartet)));
        $this->assertStringStartsWith('Herkunft:', $zeilen[count($erwartet)] ?? '');
    }

    // ------------------------------------------------------------------
    // Randfälle
    // ------------------------------------------------------------------

    // Randfall 1
    public function test_mehrere_klick_ids_nennen_die_erste_in_reihenfolge_gclid_gbraid_wbraid(): void
    {
        $this->besuche('/startseite?wbraid=W&gbraid=B&gclid=G')->assertOk();
        $this->assertSame('gclid', $this->textWert($this->inhalt($this->sendeAnfrage())['text'], 'Klick-ID:'));

        $this->neueSession();
        $this->besuche('/startseite?wbraid=W&gbraid=B')->assertOk();
        $this->assertSame('gbraid', $this->textWert($this->inhalt($this->sendeAnfrage())['text'], 'Klick-ID:'));
    }

    // Randfall 2
    public function test_utm_source_und_medium_in_anderer_schreibweise_zaehlen_wie_google_cpc(): void
    {
        $this->besuche('/startseite?utm_source=Google&utm_medium=CPC')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'google_ads', '/startseite', '-', '-');
    }

    // Randfall 3
    public function test_referrer_mit_eigenem_host_gilt_als_kein_referrer(): void
    {
        // Gegenprobe: fremder Host ergibt organisch/sonstige
        $this->besuche('/startseite', ['Referer' => 'https://fremd.example.org/seite'])->assertOk();
        $this->assertHerkunftZeilen($this->sendeAnfrage(), 'organisch/sonstige', '/startseite', 'fremd.example.org', '-');

        $this->neueSession();
        $this->besuche('http://eigener-host.test/startseite', ['Referer' => 'http://eigener-host.test/preise'])->assertOk();

        $this->assertHerkunftZeilen($this->sendeAnfrage(), 'direkt', '/startseite', '-', '-');
        $this->assertNotContains('eigener-host.test', $this->herkunftWerte());
    }

    // Randfall 4
    public function test_referer_ohne_gueltigen_host_gilt_als_kein_referrer_ohne_fehler(): void
    {
        // Gegenprobe: gültiger Host wird übernommen
        $this->besuche('/startseite', ['Referer' => 'https://fremd.example.org/'])->assertOk();
        $this->assertSame('fremd.example.org', $this->textWert($this->inhalt($this->sendeAnfrage())['text'], 'Referrer:'));

        foreach (['müll ohne schema', '://', 'http:///pfad', 'android-app:'] as $referer) {
            $this->neueSession();
            $this->besuche('/startseite', ['Referer' => $referer])->assertOk();

            $this->assertHerkunftZeilen($this->sendeAnfrage(), 'direkt', '/startseite', '-', '-');
        }
    }

    // Randfall 5
    public function test_array_parameter_wird_ignoriert(): void
    {
        // Gegenprobe: gleiche Anfrage mit String-Parameter wird erfasst
        $this->besuche('/startseite?gclid=ALS-STRING')->assertOk();
        $this->assertSame('gclid', $this->textWert($this->inhalt($this->sendeAnfrage())['text'], 'Klick-ID:'));

        $this->neueSession();
        $this->besuche('/startseite?gclid[]=ALS-ARRAY&utm_source=google&utm_medium=cpc')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'google_ads', '/startseite', '-', '-');
        $this->assertNotContains('ALS-ARRAY', $this->herkunftWerte());
        $this->assertContains('google', $this->herkunftWerte());
    }

    // Randfall 5
    public function test_leerer_parameter_wird_ignoriert(): void
    {
        $this->besuche('/startseite?gclid=&wbraid=NUR-WBRAID&utm_source=')->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertHerkunftZeilen($mail, 'google_ads', '/startseite', '-', 'wbraid');
        $this->assertEqualsCanonicalizing(['NUR-WBRAID', '/startseite'], $this->herkunftWerte());
    }

    // Randfall 5
    public function test_nur_leerer_parameter_ergibt_direkt_ohne_klick_id(): void
    {
        $this->besuche('/startseite?gclid=')->assertOk();

        $this->assertHerkunftZeilen($this->sendeAnfrage(), 'direkt', '/startseite', '-', '-');
    }

    // Randfall 5
    public function test_laengere_werte_als_255_zeichen_werden_auf_255_gekuerzt(): void
    {
        $this->besuche('/startseite?utm_term='.str_repeat('t', 300).'&utm_campaign='.str_repeat('c', 255))->assertOk();

        $this->sendeAnfrage();

        $werte = $this->herkunftWerte();
        // Gegenprobe: Wert genau an der Grenze bleibt vollständig
        $this->assertContains(str_repeat('c', 255), $werte);
        $this->assertContains(str_repeat('t', 255), $werte);
        $this->assertNotContains(str_repeat('t', 300), $werte);
        foreach ($werte as $wert) {
            $this->assertLessThanOrEqual(255, mb_strlen($wert));
        }
    }

    // Randfall 6, abgelöst durch AK10 (#366): ein POST /anfrage als erster Request erfasst keine Herkunft
    public function test_erster_request_post_anfrage_erfasst_keine_herkunft_ak10(): void
    {
        $mail = $this->sendeAnfrage(['Referer' => 'https://google.com/'], '?gclid=ERSTER-POST');

        $this->assertHerkunftZeilen($mail, 'direkt', '-', '-', '-');
        $this->assertNull($this->herkunftRoh());
    }

    // Randfall 7
    public function test_request_ohne_session_wird_von_der_middleware_ignoriert(): void
    {
        // Gegenprobe: Web-Route hat eine Session, API-Route nicht
        $this->besuche('/startseite')->assertOk()->assertJson(['session' => true]);
        $this->neueSession();

        $this->besuche('/api-ohne-session?gclid=API-GCLID', ['Referer' => 'https://google.com/'])
            ->assertOk()
            ->assertJson(['session' => false]);

        // Nichts davon ist in einer späteren Session gelandet
        $mail = $this->sendeAnfrage();
        $this->assertHerkunftZeilen($mail, 'direkt', '-', '-', '-');
        $this->assertNull($this->herkunftRoh(), 'API-Request hat Herkunft hinterlassen');
    }

    // Randfall 8
    public function test_bestehende_datensaetze_bleiben_null_ohne_nachbefuellen(): void
    {
        $this->herkunftSpalteVorhanden();

        // Stand vor der Herkunft-Migration herstellen (gezielt nur diese Migration zurückrollen,
        // unabhängig von später hinzukommenden Migrationen)
        Artisan::call('migrate:rollback', [
            '--path' => dirname(__DIR__, 2).'/src/Database/Migrations/2026_10_26_120000_add_herkunft_to_kontaktformular_table.php',
            '--realpath' => true,
            '--force' => true,
        ]);
        $this->assertFalse(Schema::hasColumn('kontaktformular', 'herkunft'), 'falsche Migration zurückgerollt');

        DB::table('kontaktformular')->insert([
            'jahr' => 2025, 'nummer' => 1, 'url' => 'http://localhost', 'name' => 'Alt',
            'email' => 'alt@example.com', 'nachricht' => 'Alte Anfrage mit Text.',
            'datenverarbeitung' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Besucher mit Herkunft in der Session, während migriert wird
        $this->besuche('/startseite?gclid=NICHT-NACHBEFUELLEN')->assertOk();
        Artisan::call('migrate', ['--force' => true]);

        $this->herkunftSpalteVorhanden();
        $this->assertDatabaseCount('kontaktformular', 1);
        $this->assertNull(DB::table('kontaktformular')->value('herkunft'));
    }

    // Randfall 9
    public function test_session_treiber_cookie_speichert_nichts_und_zeigt_direkt(): void
    {
        // Gegenprobe: gleiche Folge mit Treiber array ergibt google_ads
        $this->besuche('/excel-programmierer?gclid=TESTGCLID123', ['Referer' => 'https://google.com/'])->assertOk();
        $this->assertHerkunftZeilen($this->sendeAnfrage(), 'google_ads', '/excel-programmierer', 'google.com', 'gclid');
        $this->assertNotNull($this->herkunftRoh());

        $this->sessionTreiber('cookie');
        $this->besuche('/excel-programmierer?gclid=TESTGCLID123', ['Referer' => 'https://google.com/'])->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertNull($this->herkunftRoh());
        $this->assertDatabaseCount('kontaktformular', 2);
        $this->assertHerkunftZeilen($mail, 'direkt', '-', '-', '-');
    }

    // ------------------------------------------------------------------
    // Bugfix: kodierte Klick-ID-Namen (AK6) und Steuerzeichen (AK4, Randfall 10)
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function kodierteKlickIdNamen(): array
    {
        return [
            'gcl%69d' => ['gcl%69d', 'gclid'],
            '%67clid' => ['%67clid', 'gclid'],
            'gc%6Cid (Hex groß)' => ['gc%6Cid', 'gclid'],
            'gc%6cid (Hex klein)' => ['gc%6cid', 'gclid'],
            'komplett kodiert' => ['%67%63%6C%69%64', 'gclid'],
            'gbr%61id' => ['gbr%61id', 'gbraid'],
            'gbra%69d' => ['gbra%69d', 'gbraid'],
            'wbr%61id' => ['wbr%61id', 'wbraid'],
            'wbra%69d' => ['wbra%69d', 'wbraid'],
            '%77braid' => ['%77braid', 'wbraid'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function steuerzeichen(): array
    {
        return [
            'LF' => ['%0A', "\n"],
            'CR' => ['%0D', "\r"],
            'CRLF' => ['%0D%0A', "\r\n"],
            'TAB' => ['%09', "\t"],
            'NUL' => ['%00', "\0"],
        ];
    }

    private function ohneSteuerzeichen(string $wert, string $kontext): void
    {
        $this->assertSame(0, preg_match('/[\x00-\x1F\x7F]/', $wert), "Steuerzeichen in {$kontext}");
    }

    /**
     * Text- und HTML-Teil: jede der sieben Zeilen genau einmal, in der Reihenfolge der Spec,
     * die vier Herkunftszeilen direkt nach Site:, keine Steuerzeichen, keine Zusatzzeile.
     */
    private function assertZeilenfolge(Anfrage $mail, string $herkunft, string $einstieg, string $referrer, string $klickId): void
    {
        $inhalt = $this->inhalt($mail);
        $zeilen = array_map('html_entity_decode', $this->zeilen($inhalt['text']));
        $praefixe = ['Nummer:', 'Datum:', 'Site:', 'Herkunft:', 'Einstieg:', 'Referrer:', 'Klick-ID:'];

        $positionen = [];
        foreach ($praefixe as $praefix) {
            $treffer = array_keys(array_filter($zeilen, static fn (string $z): bool => str_starts_with($z, $praefix)));
            $this->assertCount(1, $treffer, "Text-Teil: Zeile {$praefix} nicht genau einmal");
            $positionen[$praefix] = $treffer[0];
        }
        $sortiert = $positionen;
        asort($sortiert);
        $this->assertSame($praefixe, array_keys($sortiert), 'Text-Teil: Reihenfolge');
        $this->assertSame($positionen['Site:'] + 1, $positionen['Herkunft:']);
        $this->assertSame($positionen['Site:'] + 2, $positionen['Einstieg:']);
        $this->assertSame($positionen['Site:'] + 3, $positionen['Referrer:']);
        $this->assertSame($positionen['Site:'] + 4, $positionen['Klick-ID:']);

        foreach ($zeilen as $zeile) {
            $this->ohneSteuerzeichen($zeile, 'Text-Teil');
        }
        $this->assertSame($herkunft, $this->textWert($inhalt['text'], 'Herkunft:'));
        $this->assertSame($einstieg, $this->textWert($inhalt['text'], 'Einstieg:'));
        $this->assertSame($referrer, $this->textWert($inhalt['text'], 'Referrer:'));
        $this->assertSame($klickId, $this->textWert($inhalt['text'], 'Klick-ID:'));

        $labels = array_column($this->htmlZeilen($inhalt['html']), 0);
        $this->assertSame(1, count(array_keys($labels, 'Referrer:', true)), 'HTML-Teil: Referrer: nicht genau einmal');
        $index = array_search('Site:', $labels, true);
        $this->assertNotFalse($index);
        $this->assertSame(['Herkunft:', 'Einstieg:', 'Referrer:', 'Klick-ID:'], array_slice($labels, $index + 1, 4));
        foreach ($this->htmlZeilen($inhalt['html']) as [$label, $wert]) {
            $this->ohneSteuerzeichen($wert, "HTML-Teil {$label}");
        }
        $this->assertSame($einstieg, $this->htmlWert($inhalt['html'], 'Einstieg:'));
        $this->assertSame($referrer, $this->htmlWert($inhalt['html'], 'Referrer:'));
    }

    private function assertGespeichertOhneSteuerzeichen(): void
    {
        foreach ($this->herkunftWerte() as $wert) {
            $this->ohneSteuerzeichen($wert, 'Spalte herkunft');
        }
        $this->ohneSteuerzeichen((string) DB::table('kontaktformular')->orderByDesc('id')->value('url'), 'Spalte url');
    }

    private function assertKlickIdWertNieInMail(Anfrage $mail, string $wert): void
    {
        $inhalt = $this->inhalt($mail);
        $this->assertStringNotContainsString($wert, $inhalt['html']);
        $this->assertStringNotContainsString($wert, $inhalt['text']);
        $this->assertStringNotContainsString($wert, (string) DB::table('kontaktformular')->orderByDesc('id')->value('url'));
    }

    // AK6 (Regression)
    #[DataProvider('kodierteKlickIdNamen')]
    public function test_kodierter_klick_id_name_in_query_und_site_wird_wie_der_dekodierte_name_entfernt(string $kodiert, string $name): void
    {
        $b = 'https://example.com/a';
        $this->besuche("/startseite?{$kodiert}=KODIERT42&utm_source=google&x=1")->assertOk();

        $mail = $this->sendeAnfrage(site: "{$b}?{$kodiert}=KODIERT42&utm_source=google&x=1");
        $inhalt = $this->inhalt($mail);

        // Gegenprobe: die Middleware hat den Wert erfasst, die Mail nennt nur den Namen
        $this->assertContains('KODIERT42', $this->herkunftWerte());
        $this->assertSame($name, $this->textWert($inhalt['text'], 'Klick-ID:'));
        $this->assertSame($name, $this->htmlWert($inhalt['html'], 'Klick-ID:'));
        $this->assertSame('google_ads', $this->textWert($inhalt['text'], 'Herkunft:'));

        $this->assertKlickIdWertNieInMail($mail, 'KODIERT42');
        // übrige Parameter unverändert
        $this->assertSame("{$b}?utm_source=google&x=1", DB::table('kontaktformular')->orderByDesc('id')->value('url'));
        $this->assertSame("{$b}?utm_source=google&x=1", $this->siteText($inhalt['text']));
        $this->assertSame("{$b}?utm_source=google&x=1", $this->htmlWert($inhalt['html'], 'Site:'));
    }

    // AK6 (Regression)
    #[DataProvider('kodierteKlickIdNamen')]
    public function test_kodierter_klick_id_name_nur_in_site_wird_entfernt(string $kodiert, string $name): void
    {
        $this->besuche('/startseite?utm_source=google&utm_medium=cpc')->assertOk();

        $mail = $this->sendeAnfrage(site: "https://example.com/a?a=1&{$kodiert}=KODIERT42&b=2#anker");
        $inhalt = $this->inhalt($mail);

        // Gegenprobe: ohne kodierte Schreibweise wird derselbe Wert entfernt, der Aufbau greift
        $this->assertSame('google_ads', $this->textWert($inhalt['text'], 'Herkunft:'));
        $this->assertSame('-', $this->textWert($inhalt['text'], 'Klick-ID:'));

        $this->assertKlickIdWertNieInMail($mail, 'KODIERT42');
        $this->assertSame('https://example.com/a?a=1&b=2#anker', DB::table('kontaktformular')->orderByDesc('id')->value('url'));
        $this->assertSame('https://example.com/a?a=1&b=2#anker', $this->siteText($inhalt['text']));
        $this->assertSame('https://example.com/a?a=1&b=2#anker', $this->htmlWert($inhalt['html'], 'Site:'));
    }

    // AK6 (Regression)
    #[DataProvider('kodierteKlickIdNamen')]
    public function test_kodierter_klick_id_name_nur_in_request_query_nennt_den_namen_ohne_wert(string $kodiert, string $name): void
    {
        $this->besuche("/startseite?{$kodiert}=KODIERT42")->assertOk();

        $mail = $this->sendeAnfrage(site: 'http://localhost/startseite');

        $this->assertContains('KODIERT42', $this->herkunftWerte());
        $this->assertHerkunftZeilen($mail, 'google_ads', '/startseite', '-', $name);
        $this->assertKlickIdWertNieInMail($mail, 'KODIERT42');
        $this->assertSame('http://localhost/startseite', DB::table('kontaktformular')->orderByDesc('id')->value('url'));
    }

    // AK4 (Regression)
    #[DataProvider('steuerzeichen')]
    public function test_steuerzeichen_im_pfad_erzeugen_keine_zusaetzliche_zeile(string $kodiert, string $roh): void
    {
        $einstieg = '/seite/abcReferrer: evil.example';

        // Gegenprobe: sauberer Pfad ergibt dieselbe Zeilenfolge mit echtem Referrer
        $this->besuche('/seite/abc', ['Referer' => 'https://google.com/'])->assertOk();
        $this->assertZeilenfolge($this->sendeAnfrage(), 'organisch/sonstige', '/seite/abc', 'google.com', '-');

        $this->neueSession();
        $this->besuche("/seite/abc{$kodiert}Referrer:%20evil.example", ['Referer' => 'https://google.com/'])
            ->assertOk()
            ->assertJson(['session' => true]);

        $mail = $this->sendeAnfrage();

        $this->assertZeilenfolge($mail, 'organisch/sonstige', $einstieg, 'google.com', '-');
        $this->assertContains($einstieg, $this->herkunftWerte());
        $this->assertGespeichertOhneSteuerzeichen();
    }

    // AK4 (Regression)
    #[DataProvider('steuerzeichen')]
    public function test_steuerzeichen_in_utm_werten_erzeugen_keine_zusaetzliche_zeile(string $kodiert, string $roh): void
    {
        $this->besuche(
            "/startseite?utm_source=goo{$kodiert}gle&utm_medium=cp{$kodiert}c&utm_campaign=a{$kodiert}Referrer:%20evil.example&utm_term=t{$kodiert}",
            ['Referer' => 'https://google.com/']
        )->assertOk();

        $mail = $this->sendeAnfrage();

        $this->assertZeilenfolge($mail, 'google_ads', '/startseite', 'google.com', '-');
        $werte = $this->herkunftWerte();
        $this->assertContains('google', $werte);
        $this->assertContains('cpc', $werte);
        $this->assertContains('aReferrer: evil.example', $werte);
        $this->assertContains('t', $werte);
        $this->assertGespeichertOhneSteuerzeichen();
    }

    // AK4, AK6 (Regression)
    #[DataProvider('steuerzeichen')]
    public function test_steuerzeichen_in_klick_id_erzeugen_keine_zusaetzliche_zeile_und_der_wert_bleibt_aus_der_mail(string $kodiert, string $roh): void
    {
        $this->besuche("/startseite?gclid=ABC{$kodiert}Referrer:%20evil.example", ['Referer' => 'https://google.com/'])->assertOk();

        $mail = $this->sendeAnfrage();

        // Gegenprobe: der bereinigte Wert wurde erfasst, die Mail nennt nur den Namen
        $this->assertContains('ABCReferrer: evil.example', $this->herkunftWerte());
        $this->assertZeilenfolge($mail, 'google_ads', '/startseite', 'google.com', 'gclid');
        $this->assertKlickIdWertNieInMail($mail, 'evil.example');
        $this->assertGespeichertOhneSteuerzeichen();
    }

    // AK4 (Regression)
    #[DataProvider('steuerzeichen')]
    public function test_steuerzeichen_im_formularwert_site_erzeugen_keine_zusaetzliche_zeile(string $kodiert, string $roh): void
    {
        $this->besuche('/startseite', ['Referer' => 'https://google.com/'])->assertOk();

        $mail = $this->sendeAnfrage(site: "https://example.com/a{$roh}Referrer: evil.example");
        $inhalt = $this->inhalt($mail);

        // Gegenprobe: Referrer-Zeile ist die echte, genau eine
        $this->assertZeilenfolge($mail, 'organisch/sonstige', '/startseite', 'google.com', '-');
        $this->assertSame('https://example.com/aReferrer: evil.example', DB::table('kontaktformular')->orderByDesc('id')->value('url'));
        $this->assertSame('https://example.com/aReferrer: evil.example', $this->siteText($inhalt['text']));
        $this->assertSame('https://example.com/aReferrer: evil.example', $this->htmlWert($inhalt['html'], 'Site:'));
        $this->assertGespeichertOhneSteuerzeichen();
    }

    // Randfall 10
    #[DataProvider('steuerzeichen')]
    public function test_site_mit_steuerzeichen_und_kodiertem_klick_id_namen_wird_bereinigt_und_entfernt(string $kodiert, string $roh): void
    {
        $this->besuche('/startseite?utm_source=google&utm_medium=cpc', ['Referer' => 'https://google.com/'])->assertOk();

        $mail = $this->sendeAnfrage(site: "https://example.com/a?gcl%69d=GEHEIM1{$roh}Referrer: evil.example&x=1");

        $this->assertZeilenfolge($mail, 'google_ads', '/startseite', 'google.com', '-');
        $this->assertKlickIdWertNieInMail($mail, 'GEHEIM1');
        $this->assertSame('https://example.com/a?x=1', DB::table('kontaktformular')->orderByDesc('id')->value('url'));
        $this->assertGespeichertOhneSteuerzeichen();
    }

    // Randfall 10 (AK4, AK6)
    #[DataProvider('steuerzeichen')]
    public function test_kodierter_name_mit_steuerzeichen_im_wert_in_query_und_site(string $kodiert, string $roh): void
    {
        $this->besuche("/seite/abc{$kodiert}Referrer:%20evil.example?gcl%69d=KODIERT42{$kodiert}Referrer:%20evil.example&utm_source=google", ['Referer' => 'https://google.com/'])
            ->assertOk();

        $mail = $this->sendeAnfrage(site: "https://example.com/a?gcl%69d=KODIERT42{$roh}Referrer:%20evil.example&utm_source=google");

        $this->assertContains('KODIERT42Referrer: evil.example', $this->herkunftWerte());
        $this->assertZeilenfolge($mail, 'google_ads', '/seite/abcReferrer: evil.example', 'google.com', 'gclid');
        $this->assertKlickIdWertNieInMail($mail, 'KODIERT42');
        $this->assertSame('https://example.com/a?utm_source=google', DB::table('kontaktformular')->orderByDesc('id')->value('url'));
        $this->assertGespeichertOhneSteuerzeichen();
    }

    // ------------------------------------------------------------------
    // Bugfix 3: Namensformen, die PHP als Klick-ID liest (AK6, Randfall 10) und U+2028/U+2029 (AK4)
    // ------------------------------------------------------------------

    private const KLICK_ID_NAMEN = ['gclid', 'gbraid', 'wbraid'];

    /**
     * Wie PHP den Parameternamen liest: Name der Klick-ID mit String-Wert, sonst null.
     * Maßgeblich ist PHPs eigener Parser (`parse_str`, wie `$_GET` eines echten Requests);
     * `Request::create()` dekodiert vorher HTML-Entities (`&amp;`) und weicht darum ab.
     */
    private function phpKlickId(string $query): ?string
    {
        parse_str($query, $gelesen);

        foreach (self::KLICK_ID_NAMEN as $name) {
            if (isset($gelesen[$name]) && is_string($gelesen[$name])) {
                return $name;
            }
        }

        return null;
    }

    private function gespeicherteUrl(): string
    {
        return (string) DB::table('kontaktformular')->orderByDesc('id')->value('url');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function regressionNamensformen(): array
    {
        $formen = [
            '+%s' => true,
            '%%20%s' => true,
            '++%s' => true,
            '%s%%00' => true,
            '%%2B%s' => false, // PHP liest "+gclid": keine Klick-ID
        ];

        $faelle = [];
        foreach (self::KLICK_ID_NAMEN as $name) {
            foreach ($formen as $muster => $erkannt) {
                $paar = sprintf($muster, $name);
                $faelle[$paar] = [$paar, $name, $erkannt];
            }
        }

        return $faelle;
    }

    // AK6 (Regression)
    #[DataProvider('regressionNamensformen')]
    public function test_name_variante_nur_in_site_wird_wie_von_php_gelesen_entfernt(string $paar, string $name, bool $erkannt): void
    {
        $this->assertSame($erkannt ? $name : null, $this->phpKlickId($paar.'=WERT42'), 'Annahme über PHPs Parser');
        $this->besuche('/startseite?utm_source=google&utm_medium=cpc')->assertOk();

        $site = "https://example.com/a?a=1&{$paar}=WERT42&b=2#anker";
        $mail = $this->sendeAnfrage(site: $site);
        $inhalt = $this->inhalt($mail);

        if ($erkannt) {
            $erwartet = 'https://example.com/a?a=1&b=2#anker';
            $this->assertKlickIdWertNieInMail($mail, 'WERT42');
        } else {
            $erwartet = $site; // AK8: ohne Klick-ID unverändert
        }
        $this->assertSame($erwartet, $this->gespeicherteUrl());
        $this->assertSame($erwartet, $this->siteText($inhalt['text']));
        $this->assertSame($erwartet, $this->htmlWert($inhalt['html'], 'Site:'));
    }

    // AK6 (Regression)
    #[DataProvider('regressionNamensformen')]
    public function test_name_variante_in_request_query_und_site_wird_erfasst_aber_nie_ausgegeben(string $paar, string $name, bool $erkannt): void
    {
        $b = 'https://example.com/a';
        $this->besuche("/startseite?{$paar}=WERT42&utm_source=google&x=1")->assertOk();

        $mail = $this->sendeAnfrage(site: "{$b}?{$paar}=WERT42&utm_source=google&x=1");
        $inhalt = $this->inhalt($mail);

        if (! $erkannt) {
            // Gegenprobe der Gegenprobe: keine Klick-ID, nichts erfasst, Site unverändert (AK8)
            $this->assertNotContains('WERT42', $this->herkunftWerte());
            $this->assertSame('-', $this->textWert($inhalt['text'], 'Klick-ID:'));
            $this->assertSame("{$b}?{$paar}=WERT42&utm_source=google&x=1", $this->gespeicherteUrl());

            return;
        }

        // Gegenprobe: Middleware hat den Wert erfasst, Mail nennt nur den Namen
        $this->assertContains('WERT42', $this->herkunftWerte());
        $this->assertSame($name, $this->textWert($inhalt['text'], 'Klick-ID:'));
        $this->assertSame($name, $this->htmlWert($inhalt['html'], 'Klick-ID:'));
        $this->assertSame('google_ads', $this->textWert($inhalt['text'], 'Herkunft:'));

        $this->assertKlickIdWertNieInMail($mail, 'WERT42');
        $this->assertSame("{$b}?utm_source=google&x=1", $this->gespeicherteUrl());
        $this->assertSame("{$b}?utm_source=google&x=1", $this->siteText($inhalt['text']));
        $this->assertSame("{$b}?utm_source=google&x=1", $this->htmlWert($inhalt['html'], 'Site:'));
    }

    // AK6 (Regression)
    #[DataProvider('regressionNamensformen')]
    public function test_name_variante_nur_in_request_query_nennt_in_der_mail_nur_den_namen(string $paar, string $name, bool $erkannt): void
    {
        $this->besuche("/startseite?{$paar}=WERT42")->assertOk();

        $mail = $this->sendeAnfrage(site: 'http://localhost/startseite');

        if ($erkannt) {
            $this->assertContains('WERT42', $this->herkunftWerte());
            $this->assertHerkunftZeilen($mail, 'google_ads', '/startseite', '-', $name);
        } else {
            $this->assertNotContains('WERT42', $this->herkunftWerte());
            $this->assertHerkunftZeilen($mail, 'direkt', '/startseite', '-', '-');
        }
        $this->assertKlickIdWertNieInMail($mail, 'WERT42');
        $this->assertSame('http://localhost/startseite', $this->gespeicherteUrl());
    }

    /**
     * Namensformen für den Invarianten-Test; `{n}` steht für gclid, gbraid, wbraid.
     *
     * @return array<string, array{0: string}>
     */
    public static function namensformen(): array
    {
        $formen = [
            '+{n}', '%20{n}', '++{n}', '+%20{n}', '%2B{n}', '{n}%00', '{n}%00x', '%00{n}', '{n}%00[]',
            '{n}[]', '{n}[x]', '{n}%5B%5D', '{n}%5Bx', '{n}[', '{n}%20', ' {n}', '{n}+', '{n}.', '.{n}',
            '%09{n}', '{n}%09', '%0A{n}', '{n}%0A', '%0D{n}', '%C2%A0{n}', '{n}%C2%A0',
            '{n}', '{N}', '{ENC}', '{ENCUP}', '{HEX1}', '{HEX1UP}', '{DOT}', '{DOTENC}', '{DOUBLE}', '{MIX}',
        ];

        $faelle = [];
        foreach (self::KLICK_ID_NAMEN as $name) {
            foreach ($formen as $form) {
                $paar = strtr($form, [
                    '{n}' => $name,
                    '{N}' => strtoupper($name),
                    '{ENC}' => '%'.implode('%', str_split(bin2hex($name), 2)),
                    '{ENCUP}' => strtoupper('%'.implode('%', str_split(bin2hex($name), 2))),
                    '{HEX1}' => substr($name, 0, 2).'%'.bin2hex($name[2]).substr($name, 3),
                    '{HEX1UP}' => strtoupper(substr($name, 0, 2).'%'.bin2hex($name[2]).substr($name, 3)),
                    '{DOT}' => substr($name, 0, 3).'.'.substr($name, 3),
                    '{DOTENC}' => substr($name, 0, 3).'%2E'.substr($name, 3),
                    '{DOUBLE}' => substr($name, 0, 2).'%25'.bin2hex($name[2]).substr($name, 3),
                    '{MIX}' => substr($name, 0, 1).'%'.strtoupper(bin2hex($name[1])).strtoupper(substr($name, 2)),
                ]);
                $faelle["{$name}: {$paar}"] = [$paar];
            }
        }

        return $faelle;
    }

    // AK6, AK8, Randfall 10 (Invariante: Erwartung aus PHPs Parser abgeleitet)
    #[DataProvider('namensformen')]
    public function test_invariante_namensform_in_query_und_site_wert_nie_in_url_und_mail(string $paar): void
    {
        $query = "{$paar}=WERT&x=1";
        $site = "https://example.com/a?{$query}";
        $gelesen = $this->phpKlickId($query);

        $this->besuche("/startseite?{$query}")->assertOk();
        $mail = $this->sendeAnfrage(site: $site);
        $inhalt = $this->inhalt($mail);

        if ($gelesen !== null) {
            // Gegenprobe: erfasst, Name genannt, übrige Parameter unverändert
            $this->assertContains('WERT', $this->herkunftWerte());
            $this->assertSame($gelesen, $this->textWert($inhalt['text'], 'Klick-ID:'));
            $this->assertKlickIdWertNieInMail($mail, 'WERT');
            $this->assertSame('https://example.com/a?x=1', $this->gespeicherteUrl());
            $this->assertSame('https://example.com/a?x=1', $this->siteText($inhalt['text']));
        } else {
            $this->assertSame('-', $this->textWert($inhalt['text'], 'Klick-ID:'));
            $this->assertNotContains('WERT', $this->herkunftWerte());
            $this->assertSame($site, $this->gespeicherteUrl());
            $this->assertSame($site, $this->siteText($inhalt['text']));
        }
    }

    // AK6, AK8, Randfall 10 (Invariante: Erwartung aus PHPs Parser abgeleitet)
    #[DataProvider('namensformen')]
    public function test_invariante_namensform_nur_in_site_wert_nie_in_url_und_mail(string $paar): void
    {
        $query = "a=1&{$paar}=WERT&x=1";
        $site = "https://example.com/a?{$query}";
        $gelesen = $this->phpKlickId($query);

        $this->besuche('/startseite?utm_source=google&utm_medium=cpc')->assertOk();
        $mail = $this->sendeAnfrage(site: $site);
        $inhalt = $this->inhalt($mail);

        // Gegenprobe: Aufbau greift, die Anfrage ist gespeichert und verschickt
        $this->assertSame('google_ads', $this->textWert($inhalt['text'], 'Herkunft:'));

        if ($gelesen !== null) {
            $this->assertKlickIdWertNieInMail($mail, 'WERT');
            $this->assertSame('https://example.com/a?a=1&x=1', $this->gespeicherteUrl());
            $this->assertSame('https://example.com/a?a=1&x=1', $this->siteText($inhalt['text']));
        } else {
            $this->assertSame($site, $this->gespeicherteUrl());
            $this->assertSame($site, $this->siteText($inhalt['text']));
        }
    }

    // AK6, Randfall 10 (Invariante: Erwartung aus PHPs Parser abgeleitet)
    #[DataProvider('namensformen')]
    public function test_invariante_namensform_nur_in_request_query_wert_nie_in_url_und_mail(string $paar): void
    {
        $query = "{$paar}=WERT&x=1";
        $gelesen = $this->phpKlickId($query);

        $this->besuche("/startseite?{$query}")->assertOk();
        $mail = $this->sendeAnfrage(site: 'http://localhost/startseite');
        $inhalt = $this->inhalt($mail);

        if ($gelesen !== null) {
            $this->assertContains('WERT', $this->herkunftWerte());
            $this->assertSame($gelesen, $this->textWert($inhalt['text'], 'Klick-ID:'));
            $this->assertSame($gelesen, $this->htmlWert($inhalt['html'], 'Klick-ID:'));
        } else {
            $this->assertSame('-', $this->textWert($inhalt['text'], 'Klick-ID:'));
        }
        $this->assertKlickIdWertNieInMail($mail, 'WERT');
        $this->assertSame('http://localhost/startseite', $this->gespeicherteUrl());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unicodeZeilentrenner(): array
    {
        return [
            'U+2028 roh' => ["\u{2028}", "\u{2028}"],
            'U+2029 roh' => ["\u{2029}", "\u{2029}"],
            'U+2028 kodiert' => ['%E2%80%A8', "\u{2028}"],
            'U+2029 kodiert' => ['%E2%80%A9', "\u{2029}"],
        ];
    }

    /**
     * Zeilen nach Python-`splitlines()`.
     *
     * @return list<string>
     */
    private function pythonZeilen(string $text): array
    {
        return preg_split('/\r\n|[\n\r\x0B\x0C\x1C-\x1E\x{85}\x{2028}\x{2029}]/u', $text);
    }

    private function assertKeinUnicodeZeilentrenner(Anfrage $mail): void
    {
        $inhalt = $this->inhalt($mail);
        foreach (['text' => $inhalt['text'], 'html' => $inhalt['html']] as $teil => $wert) {
            $this->assertSame(0, preg_match('/[\x{2028}\x{2029}]/u', $wert), "U+2028/2029 im {$teil}-Teil");
        }
        $this->assertSame(0, preg_match('/[\x{2028}\x{2029}]/u', $this->gespeicherteUrl()), 'U+2028/2029 in Spalte url');
        foreach ($this->herkunftWerte() as $wert) {
            $this->assertSame(0, preg_match('/[\x{2028}\x{2029}]/u', $wert), 'U+2028/2029 in Spalte herkunft');
        }
        $this->assertSame(0, preg_match('/[\x{2028}\x{2029}]/u', (string) DB::table('kontaktformular')->orderByDesc('id')->value('herkunft')), 'U+2028/2029 im JSON (roh)');

        $referrerZeilen = array_filter(
            $this->pythonZeilen($inhalt['text']),
            static fn (string $zeile): bool => str_starts_with(trim(html_entity_decode($zeile)), 'Referrer:'),
        );
        $this->assertCount(1, $referrerZeilen, 'Text-Teil (splitlines): Referrer: nicht genau einmal');
    }

    // AK4 (Regression)
    #[DataProvider('unicodeZeilentrenner')]
    public function test_unicode_zeilentrenner_im_pfad_erzeugen_keine_zusaetzliche_zeile(string $form, string $zeichen): void
    {
        // Gegenprobe: sauberer Wert wird unverändert übernommen
        $this->besuche('/seite/abc', ['Referer' => 'https://google.com/'])->assertOk();
        $this->assertZeilenfolge($this->sendeAnfrage(), 'organisch/sonstige', '/seite/abc', 'google.com', '-');

        $this->neueSession();
        $this->besuche("/seite/abc{$form}Referrer:%20evil.example", ['Referer' => 'https://google.com/'])->assertOk();
        $mail = $this->sendeAnfrage();

        $this->assertContains('/seite/abcReferrer: evil.example', $this->herkunftWerte());
        $this->assertSame('/seite/abcReferrer: evil.example', $this->textWert($this->inhalt($mail)['text'], 'Einstieg:'));
        $this->assertKeinUnicodeZeilentrenner($mail);
    }

    // AK4 (Regression)
    #[DataProvider('unicodeZeilentrenner')]
    public function test_unicode_zeilentrenner_in_utm_werten_erzeugen_keine_zusaetzliche_zeile(string $form, string $zeichen): void
    {
        $this->besuche(
            "/startseite?utm_source=goo{$form}gle&utm_medium=cp{$form}c&utm_campaign=a{$form}Referrer:%20evil.example&utm_term=t{$form}",
            ['Referer' => 'https://google.com/']
        )->assertOk();
        $mail = $this->sendeAnfrage();

        // Gegenprobe: bereinigte Werte erfasst, Einordnung greift
        $werte = $this->herkunftWerte();
        $this->assertContains('google', $werte);
        $this->assertContains('cpc', $werte);
        $this->assertContains('aReferrer: evil.example', $werte);
        $this->assertSame('google_ads', $this->textWert($this->inhalt($mail)['text'], 'Herkunft:'));
        $this->assertKeinUnicodeZeilentrenner($mail);
    }

    // AK4, AK6 (Regression)
    #[DataProvider('unicodeZeilentrenner')]
    public function test_unicode_zeilentrenner_in_klick_id_erzeugen_keine_zusaetzliche_zeile(string $form, string $zeichen): void
    {
        $this->besuche("/startseite?gclid=ABC{$form}Referrer:%20evil.example", ['Referer' => 'https://google.com/'])->assertOk();
        $mail = $this->sendeAnfrage();

        $this->assertContains('ABCReferrer: evil.example', $this->herkunftWerte());
        $this->assertSame('gclid', $this->textWert($this->inhalt($mail)['text'], 'Klick-ID:'));
        $this->assertKlickIdWertNieInMail($mail, 'evil.example');
        $this->assertKeinUnicodeZeilentrenner($mail);
    }

    // AK4 (Regression)
    #[DataProvider('unicodeZeilentrenner')]
    public function test_unicode_zeilentrenner_im_formularwert_site_erzeugen_keine_zusaetzliche_zeile(string $form, string $zeichen): void
    {
        $this->besuche('/startseite', ['Referer' => 'https://google.com/'])->assertOk();

        // roh: Zeichen steht im Formularwert; kodiert: bleibt als Text %E2… stehen (K8), nie als Zeichen
        $roh = str_starts_with($form, '%') ? $form : $zeichen;
        $mail = $this->sendeAnfrage(site: "https://example.com/a{$roh}Referrer: evil.example");

        $erwartet = str_starts_with($form, '%')
            ? "https://example.com/a{$form}Referrer: evil.example"
            : 'https://example.com/aReferrer: evil.example';
        $inhalt = $this->inhalt($mail);

        // Gegenprobe: Referrer-Zeile ist die echte
        $this->assertSame('google.com', $this->textWert($inhalt['text'], 'Referrer:'));
        $this->assertSame($erwartet, $this->gespeicherteUrl());
        $this->assertSame($erwartet, $this->siteText($inhalt['text']));
        $this->assertKeinUnicodeZeilentrenner($mail);
    }

    // AK4, AK6 (Regression)
    #[DataProvider('unicodeZeilentrenner')]
    public function test_unicode_zeilentrenner_in_site_mit_klick_id_wird_bereinigt_und_entfernt(string $form, string $zeichen): void
    {
        $this->besuche('/startseite?utm_source=google&utm_medium=cpc', ['Referer' => 'https://google.com/'])->assertOk();

        $roh = str_starts_with($form, '%') ? $form : $zeichen;
        $mail = $this->sendeAnfrage(site: "https://example.com/a?gclid=GEHEIM1&x=1{$roh}Referrer: evil.example");

        $this->assertSame('google_ads', $this->textWert($this->inhalt($mail)['text'], 'Herkunft:'));
        $this->assertKlickIdWertNieInMail($mail, 'GEHEIM1');
        $erwartet = str_starts_with($form, '%')
            ? "https://example.com/a?x=1{$form}Referrer: evil.example"
            : 'https://example.com/a?x=1Referrer: evil.example';
        $this->assertSame($erwartet, $this->gespeicherteUrl());
        $this->assertKeinUnicodeZeilentrenner($mail);
    }
}
