<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use ITHilbert\Kontaktformular\Mail\Anfrage;
use ITHilbert\Kontaktformular\Tests\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Spec: .project/specs/features/testversand.md (#3676)
 */
final class TestversandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('kontaktformular.mailFrom', 'from@example.com');
        config()->set('kontaktformular.mailTo', 'to@example.com');
        config()->set('kontaktformular.mailBcc', 'lead@example.com');
        config()->set('kontaktformular.subject', 'Anfrage von X');
        config()->set('kontaktformular.fileDownloadUrl', 'http://localhost/kontaktformular/file/');

        Schema::dropIfExists('kontaktformular');
        Schema::create('kontaktformular', function ($table) {
            $table->id();
            $table->integer('jahr');
            $table->integer('nummer');
            $table->text('url');
            $table->string('name');
            $table->string('email');
            $table->string('telefon')->nullable();
            $table->longText('nachricht')->nullable();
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
    }

    private function einzigeMail(): Anfrage
    {
        $gesendet = Mail::sent(Anfrage::class);
        $this->assertCount(1, $gesendet);

        $mail = $gesendet->first();
        $mail->render();

        return $mail;
    }

    public function test_ak1_betreff_beginnt_mit_test_marker(): void
    {
        Mail::fake();

        $this->artisan('kontaktformular:testversand')->assertExitCode(0);

        $mail = $this->einzigeMail();
        $this->assertStringStartsWith('[TEST] ', $mail->subject);
        $this->assertStringContainsString('Anfrage von X', $mail->subject);
    }

    public function test_ak2_gleiche_empfaenger_wie_echte_anfrage(): void
    {
        Mail::fake();

        $this->artisan('kontaktformular:testversand')->assertExitCode(0);

        $mail = $this->einzigeMail();
        $this->assertTrue($mail->hasTo('to@example.com'));
        $this->assertTrue($mail->hasBcc('lead@example.com'));
    }

    public function test_ak3_testanfrage_wird_nicht_gespeichert(): void
    {
        Mail::fake();

        $this->artisan('kontaktformular:testversand')->assertExitCode(0);

        $this->assertDatabaseCount('kontaktformular', 0);
    }

    public function test_ak4_html_und_text_teil_nennen_test_in_der_ersten_zeile(): void
    {
        Mail::fake();

        $this->artisan('kontaktformular:testversand')->assertExitCode(0);

        $mail = $this->einzigeMail();

        $text = trim(view('kontaktformular::mail.anfrage_plain', $mail->buildViewData())->render());
        $ersteZeile = strtok($text, "\n");
        $this->assertStringContainsString('TEST', $ersteZeile);
        $this->assertStringContainsString('keine echte Anfrage', $ersteZeile);

        $html = view('kontaktformular::mail.anfrage', $mail->buildViewData())->render();
        $sichtbar = trim(strip_tags($html));
        $ersteHtmlZeile = trim(strtok($sichtbar, "\n"));
        $this->assertStringContainsString('TEST', $ersteHtmlZeile);
        $this->assertStringContainsString('keine echte Anfrage', $ersteHtmlZeile);
    }

    public function test_ak5_andere_adresse_ohne_bcc(): void
    {
        Mail::fake();

        $this->artisan('kontaktformular:testversand', ['--an' => 'test@example.org'])->assertExitCode(0);

        $mail = $this->einzigeMail();
        $this->assertTrue($mail->hasTo('test@example.org'));
        $this->assertFalse($mail->hasTo('to@example.com'));
        $this->assertFalse($mail->hasBcc('lead@example.com'));
    }

    public function test_ak5_ungueltige_adresse_keine_mail_und_fehlercode(): void
    {
        Mail::fake();

        $this->artisan('kontaktformular:testversand', ['--an' => 'keine-adresse'])->assertExitCode(1);

        Mail::assertNothingSent();
    }

    public function test_ak6_versandfehler_ergibt_fehlermeldung_und_fehlercode(): void
    {
        Mail::extend('wirft', static fn (): AbstractTransport => new TestversandWerfenderTransport);
        config()->set('mail.mailers.wirft', ['transport' => 'wirft']);
        config()->set('mail.default', 'wirft');
        Mail::purge('wirft');

        $this->artisan('kontaktformular:testversand')
            ->expectsOutputToContain('SMTP kaputt')
            ->assertExitCode(1);
    }

    public function test_ak7_echte_anfrage_hat_keinen_test_marker(): void
    {
        Mail::fake();

        $this->post(route('anfrage'), [
            'Name' => 'Max Muster',
            'Email' => 'max@example.com',
            'Nachricht' => 'Bitte um Rückruf wegen Angebot',
            'datenverarbeitung' => '1',
            'site' => 'http://localhost/kontakt',
        ])->assertRedirect(route('danke_formular'));

        $mail = $this->einzigeMail();
        $this->assertStringNotContainsString('[TEST]', $mail->subject);
        $this->assertStringStartsWith('Anfrage von X', $mail->subject);
    }

    public function test_ak9_meldung_ohne_bcc_wenn_mail_bcc_leer(): void
    {
        config()->set('kontaktformular.mailBcc', '');
        Mail::fake();

        $this->artisan('kontaktformular:testversand')
            ->doesntExpectOutputToContain('BCC')
            ->assertExitCode(0);
    }

    public function test_ak9_meldung_nennt_tatsaechliche_bcc_adresse(): void
    {
        Mail::fake();

        $this->artisan('kontaktformular:testversand')
            ->expectsOutputToContain('lead@example.com')
            ->assertExitCode(0);
    }

    public function test_ak10_leeres_an_ergibt_fehler_und_keine_mail(): void
    {
        Mail::fake();

        $this->artisan('kontaktformular:testversand --an=')->assertExitCode(1);

        Mail::assertNothingSent();
    }

    public function test_ak11_nummer_zeigt_test(): void
    {
        Mail::fake();

        $this->artisan('kontaktformular:testversand')->assertExitCode(0);

        $mail = $this->einzigeMail();
        $text = view('kontaktformular::mail.anfrage_plain', $mail->buildViewData())->render();
        $this->assertStringContainsString('Nummer: TEST', $text);

        $html = view('kontaktformular::mail.anfrage', $mail->buildViewData())->render();
        $this->assertMatchesRegularExpression('#<b>Nummer:</b></td>\s*<td>TEST</td>#', $html);
    }

    public function test_ak8_readme_beschreibt_testversand(): void
    {
        $readme = (string) file_get_contents(__DIR__.'/../../README.md');
        $command = substr($readme, (int) strpos($readme, '## Command'));
        $command = substr($command, 0, (int) strpos($command, "\n## ", 3) ?: null);

        $this->assertStringContainsString('kontaktformular:testversand', $command);
        $this->assertStringContainsString('Formular nach Deploy nur per Testversand prüfen', $command);
    }
}

final class TestversandWerfenderTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        throw new TransportException('SMTP kaputt');
    }

    public function __toString(): string
    {
        return 'wirft://';
    }
}
