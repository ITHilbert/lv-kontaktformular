<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use ITHilbert\Kontaktformular\Mail\Anfrage;
use ITHilbert\Kontaktformular\Models\Kontaktformular;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Throwable;

/**
 * Schickt nach einem Deploy eine als Test gekennzeichnete Anfrage-Mail (Betreff `[TEST] …`), ohne sie zu speichern.
 */
final class TestversandCommand extends Command
{
    protected $signature = 'kontaktformular:testversand
        {--an= : Nur an diese Adresse senden (ohne BCC); Standard: mailTo mit BCC laut mailBcc}';

    protected $description = 'Sendet eine als Test gekennzeichnete Anfrage-Mail (Betreff „[TEST] …“), ohne sie zu speichern.';

    public function handle(): int
    {
        $an = $this->option('an');
        $an = is_string($an) ? trim($an) : null;

        if ($an !== null && ! $this->gueltigeAdresse($an)) {
            $this->error("Ungültige Adresse für --an: {$an}. Es wurde nichts gesendet.");

            return self::FAILURE;
        }

        $mail = new Anfrage($this->testanfrage(), testversand: true);
        $empfaenger = $an ?? config('kontaktformular.mailTo');

        if ($an !== null) {
            $mail->bcc = [];
        }

        try {
            Mail::to($empfaenger)->send($mail);
        } catch (Throwable $e) {
            $this->error('Testversand fehlgeschlagen: '.$e->getMessage());

            return self::FAILURE;
        }

        $bcc = array_column($mail->bcc, 'address');
        $this->info('Testversand gesendet an '.(is_string($empfaenger) ? $empfaenger : 'mailTo')
            .($bcc === [] ? '' : ', BCC: '.implode(', ', $bcc)).'.');

        return self::SUCCESS;
    }

    private function testanfrage(): Kontaktformular
    {
        $kontakt = new Kontaktformular;
        $kontakt->name = 'Testversand';
        $kontakt->email = (string) config('kontaktformular.mailFrom');
        $kontakt->nachricht = 'Testversand nach Deploy – keine echte Anfrage.';
        $kontakt->datenverarbeitung = true;
        $kontakt->url = (string) config('app.url');
        $kontakt->created_at = now();

        return $kontakt;
    }

    private function gueltigeAdresse(string $adresse): bool
    {
        if (filter_var($adresse, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        try {
            new Address($adresse);
        } catch (RfcComplianceException) {
            return false;
        }

        return true;
    }
}
