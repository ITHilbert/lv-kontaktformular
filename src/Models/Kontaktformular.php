<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Kontaktformular extends Model
{
    use HasFactory;

    protected $table = 'kontaktformular';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = [
        'jahr',
        'nummer',
        'url',
        'herkunft',
        'name',
        'email',
        'telefon',
        'website',
        'nachricht',
        'datenverarbeitung',
        'file_name',
        'file_type',
        'file_hash',
        'file_size',
        'file_downloaded_at',
        'file_deleted_at',
    ];

    protected $casts = [
        'jahr' => 'integer',
        'nummer' => 'integer',
        'herkunft' => 'array',
        'datenverarbeitung' => 'boolean',
        'file_downloaded_at' => 'datetime',
        'file_deleted_at' => 'datetime',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        if (! isset($this->attributes['jahr'])) {
            $this->jahr = (int) date('Y');
        }
    }

    /**
     * Vergibt die Nummer erst beim Einfügen: höchste Nummer des Jahres unter Sperre lesen und einfügen
     * in einer Transaktion, damit parallele Anfragen nicht dieselbe Nummer bekommen (bis zu 3 Versuche bei Deadlock).
     *
     * @param  Builder<static>  $query
     */
    protected function performInsert(Builder $query): bool
    {
        // Vor der Transaktion merken: Eine Wiederholung nach Deadlock muss die Nummer neu vergeben.
        $nummerVorgegeben = isset($this->attributes['nummer']);

        return $this->getConnection()->transaction(function () use ($query, $nummerVorgegeben): bool {
            if (! $nummerVorgegeben) {
                $this->nummer = $this->naechsteNummer();
            }

            return parent::performInsert($query);
        }, 3);
    }

    private function naechsteNummer(): int
    {
        $maxNummer = (int) (static::query()->where('jahr', $this->jahr)->lockForUpdate()->max('nummer') ?? 0);

        return $maxNummer + 1;
    }

    public function getFileUrl(): string
    {
        $url = (string) config('kontaktformular.fileDownloadUrl');
        if (! str_ends_with($url, '/')) {
            $url .= '/';
        }

        return $url.$this->file_hash.'/'.$this->file_name.'/'.$this->id;
    }

    public function getHashWithTimestamp(): string
    {
        return $this->file_hash.'_'.$this->created_at->timestamp;
    }
}
