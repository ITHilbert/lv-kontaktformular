<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use ITHilbert\Kontaktformular\Anhangablage;
use ITHilbert\Kontaktformular\Exceptions\AnhangNichtGeloescht;
use ITHilbert\Kontaktformular\Models\Kontaktformular;

final class KontaktformularCommand extends Command
{
    private const MAX_TAGE = 3650;

    protected $signature = 'kontaktformular:delete_old_files';

    protected $description = 'Löscht Anhänge und optional Anfragen des Kontaktformulars nach den konfigurierten Fristen.';

    public function handle(): int
    {
        $dateiFrist = $this->tage(config('kontaktformular.dateien_loeschen_nach_tagen'), false);
        $anfrageFrist = $this->tage(config('kontaktformular.anfragen_loeschen_nach_tagen'), true);

        if ($dateiFrist === false) {
            $this->error('Ungültige Löschfrist für Anhänge: erlaubt sind ganze Zahlen von 1 bis '.self::MAX_TAGE.'. Es wurde nichts gelöscht.');

            return self::FAILURE;
        }

        if ($anfrageFrist === false) {
            $this->error('Ungültige Löschfrist für Anfragen: erlaubt sind ganze Zahlen von 1 bis '.self::MAX_TAGE.' oder leer. Es wurden keine Anfragen gelöscht.');
        }

        $anhaenge = 0;
        $anfragen = 0;
        /** @var array<int, true> $gescheitert IDs, deren Anhang sich nicht löschen ließ; der nächste Lauf versucht es erneut */
        $gescheitert = [];

        if (is_int($anfrageFrist)) {
            // lazyById: lädt in Blöcken nach id, auch bei großen Beständen ohne alles im Speicher
            $alte = Kontaktformular::where('created_at', '<', now()->subDays($anfrageFrist))->lazyById(200);

            foreach ($alte as $anfrage) {
                $hatteAnhang = $anfrage->file_deleted_at === null && (string) $anfrage->file_hash !== '';

                if (! $this->dateiLoeschen($anfrage)) {
                    $gescheitert[$anfrage->id] = true;

                    continue;
                }

                $anfrage->delete();
                $anhaenge += $hatteAnhang ? 1 : 0;
                $anfragen++;
            }
        }

        $zuLoeschen = Kontaktformular::where('created_at', '<', now()->subDays((int) $dateiFrist))
            ->whereNull('file_deleted_at')
            ->whereNotNull('file_hash')
            ->lazyById(200);

        foreach ($zuLoeschen as $anfrage) {
            if (isset($gescheitert[$anfrage->id])) {
                continue;
            }

            if (! $this->dateiLoeschen($anfrage)) {
                $gescheitert[$anfrage->id] = true;

                continue;
            }

            $anfrage->file_deleted_at = now();
            $anfrage->save();
            $anhaenge++;
        }

        $this->info("Gelöschte Anhänge: {$anhaenge}");
        $this->info("Gelöschte Anfragen: {$anfragen}");

        if ($gescheitert !== []) {
            $this->error('Nicht löschbare Anhänge: '.count($gescheitert).'. Einzelheiten stehen im Log, der nächste Lauf versucht es erneut.');
        }

        return $anfrageFrist === false || $gescheitert !== [] ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return int|false|null int = gültig, null = nicht gesetzt (nur wenn erlaubt), false = ungültig
     */
    private function tage(mixed $wert, bool $nullErlaubt): int|false|null
    {
        if (($wert === null || $wert === '') && $nullErlaubt) {
            return null;
        }

        if (is_bool($wert) || ! (is_int($wert) || is_string($wert))) {
            return false;
        }

        $tage = filter_var($wert, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_TAGE]]);

        return $tage === false ? false : $tage;
    }

    /**
     * Entfernt die Anhang-Datei, falls vorhanden. Gibt false zurück, wenn sie liegen bleibt (steht dann im Log).
     */
    private function dateiLoeschen(Kontaktformular $anfrage): bool
    {
        if ($anfrage->file_hash === null || $anfrage->file_hash === '') {
            return true;
        }

        try {
            (new Anhangablage)->loeschen($anfrage->file_hash);
        } catch (AnhangNichtGeloescht $e) {
            Log::error('kontaktformular: '.$e->getMessage(), [
                'anfrage_id' => $anfrage->id,
                'pfad' => $e->pfad,
                'ursache' => $e->getPrevious()?->getMessage(),
            ]);

            return false;
        }

        return true;
    }
}
