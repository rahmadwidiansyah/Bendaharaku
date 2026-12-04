<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Dilempar ketika seluruh kandidat pool AI habis.
 *
 * Berbeda dari AiProviderException biasa, exception ini membawa metadata
 * routing lengkap (attempts/failures/skipped/trace_id) agar caller bisa
 * mempersist jejak kegagalan ke ai_parse_logs — tanpa itu kegagalan pool
 * hanya tersisa sebagai teks log dan tidak bisa dianalisis dari admin panel.
 */
class AiRoutingExhaustedException extends AiProviderException
{
    /** @param array<string, mixed> $routing */
    public function __construct(string $providerName, string $detail, private array $routing = [])
    {
        parent::__construct($providerName, $detail);
    }

    /** @return array<string, mixed> */
    public function routing(): array
    {
        return $this->routing;
    }
}
