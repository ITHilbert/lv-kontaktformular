<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use ITHilbert\Kontaktformular\Models\Kontaktformular;
use ITHilbert\Kontaktformular\ValueObjects\Herkunft;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\RfcComplianceException;

final class Anfrage extends Mailable
{
    use Queueable, SerializesModels;

    public Kontaktformular $kontakt;

    public string $fileUrl;

    public string $title;

    /** @var array<string, string> Bezeichnung => Wert, in der Reihenfolge der Mail */
    public array $herkunftZeilen;

    /** Testversand (`kontaktformular:testversand`): Betreff beginnt mit `[TEST] `, Hinweis in der ersten Zeile. */
    public bool $testversand;

    public function __construct(Kontaktformular $kontakt, bool $testversand = false)
    {
        $this->kontakt = $kontakt;
        $this->testversand = $testversand;
        $this->fileUrl = $kontakt->getFileUrl();
        $this->title = $testversand
            ? '[TEST] '.config('kontaktformular.subject')
            : config('kontaktformular.subject').' ['.$kontakt->nummer.']';
        $this->herkunftZeilen = $this->herkunftZeilen($kontakt);

        $bcc = $this->bccAdressen();
        if ($bcc !== []) {
            $this->bcc($bcc);
        }
    }

    public function build(): self
    {
        $this->from(config('kontaktformular.mailFrom'))
            ->subject($this->title)
            ->replyTo($this->kontakt->email)
            ->view('kontaktformular::mail.anfrage')
            ->text('kontaktformular::mail.anfrage_plain');

        return $this;
    }

    /**
     * @return array<string, string>
     */
    private function herkunftZeilen(Kontaktformular $kontakt): array
    {
        $herkunft = Herkunft::fromArray(is_array($kontakt->herkunft) ? $kontakt->herkunft : null);

        return [
            'Herkunft' => $herkunft->kanal()->value,
            'Einstieg' => $herkunft->einstieg ?? '-',
            'Referrer' => $herkunft->referrer ?? '-',
            'Klick-ID' => $herkunft->klickId() ?? '-',
        ];
    }

    /**
     * Normalisiert `kontaktformular.mailBcc` (String mit Komma-Trennung, Array, leer); ungültige Adressen werden verworfen.
     *
     * @return list<string>
     */
    private function bccAdressen(): array
    {
        $wert = config('kontaktformular.mailBcc');
        $teile = is_array($wert) ? $wert : explode(',', is_string($wert) ? $wert : '');

        $adressen = [];
        foreach ($teile as $teil) {
            $adresse = is_string($teil) ? trim($teil) : '';
            if ($adresse === '') {
                continue;
            }
            try {
                new Address($adresse);
            } catch (RfcComplianceException) {
                // Eine kaputte Kopie-Adresse darf die Mail an mailTo nicht verhindern.
                Log::warning('kontaktformular: ungültige BCC-Adresse in mailBcc verworfen', ['adresse' => $adresse]);

                continue;
            }
            $adressen[] = $adresse;
        }

        return $adressen;
    }
}
