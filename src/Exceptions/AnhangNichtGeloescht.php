<?php

declare(strict_types=1);

namespace ITHilbert\Kontaktformular\Exceptions;

use RuntimeException;
use Throwable;

final class AnhangNichtGeloescht extends RuntimeException
{
    private function __construct(public readonly string $pfad, ?Throwable $ursache)
    {
        parent::__construct("Anhang {$pfad} konnte nicht gelöscht werden.", 0, $ursache);
    }

    public static function fuer(string $pfad, ?Throwable $ursache = null): self
    {
        return new self($pfad, $ursache);
    }
}
