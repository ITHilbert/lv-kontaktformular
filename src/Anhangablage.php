<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use ITHilbert\Kontaktformular\Exceptions\AnhangNichtGeloescht;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Einzige Stelle für Pfade und Zugriffe auf Anhänge: alles läuft über die Disk `kontaktformular.disk`.
 */
final class Anhangablage
{
    private const VERZEICHNIS = 'kontaktformular';

    public function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk((string) config('kontaktformular.disk', 'local'));
    }

    public function zipPfad(string $hash): string
    {
        return self::VERZEICHNIS.'/'.$hash.'.zip';
    }

    /**
     * Speichert den Upload auf der Disk und packt ihn (außer ZIP) zu `kontaktformular/<hash>.zip`.
     *
     * @return string der Hash (Dateiname ohne Endung)
     */
    public function speichern(UploadedFile $upload, string $dateiname, string $dateityp): string
    {
        $disk = $this->disk();
        $gespeichert = $disk->putFile(self::VERZEICHNIS, $upload);
        $hash = pathinfo((string) $gespeichert, PATHINFO_FILENAME);

        if ($dateityp !== 'zip') {
            $zip = new ZipArchive;
            $zip->open($disk->path($this->zipPfad($hash)), ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFile($disk->path((string) $gespeichert), $dateiname);
            $zip->close();

            $disk->delete((string) $gespeichert);
        }

        return $hash;
    }

    public function existiert(string $hash): bool
    {
        return $this->disk()->exists($this->zipPfad($hash));
    }

    public function lokalerPfad(string $hash): string
    {
        return $this->disk()->path($this->zipPfad($hash));
    }

    /**
     * Löscht den Anhang; eine schon fehlende Datei gilt als gelöscht.
     *
     * @throws AnhangNichtGeloescht wenn die Datei liegen bleibt, unabhängig von der Disk-Einstellung `throw`
     */
    public function loeschen(string $hash): void
    {
        $pfad = $this->zipPfad($hash);
        $this->pruefeZugriff($pfad);

        try {
            $geloescht = $this->disk()->delete($pfad);
        } catch (Throwable $e) {
            throw AnhangNichtGeloescht::fuer($pfad, $e);
        }

        if (! $geloescht) {
            throw AnhangNichtGeloescht::fuer($pfad);
        }
    }

    /**
     * Darf der Prozess einen Ordner auf dem Weg zur Datei nicht betreten, sieht eine vorhandene Datei aus wie eine fehlende,
     * und die Disk meldet das Löschen als gelungen. Geprüft wird der tiefste sichtbare Ordner.
     *
     * @throws AnhangNichtGeloescht
     */
    private function pruefeZugriff(string $pfad): void
    {
        clearstatcache();
        $ordner = dirname($this->disk()->path($pfad));

        while (! is_dir($ordner) && dirname($ordner) !== $ordner) {
            $ordner = dirname($ordner);
        }

        if (! is_executable($ordner)) {
            throw AnhangNichtGeloescht::fuer($pfad, new RuntimeException("Kein Zugriff auf den Ordner {$ordner}."));
        }
    }
}
