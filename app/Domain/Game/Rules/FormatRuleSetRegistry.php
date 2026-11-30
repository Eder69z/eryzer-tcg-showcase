<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Contracts\FormatRuleSet;
use App\Domain\Game\Data\RuleSetIdentity;
use App\Domain\Game\Enums\GameFormat;
use DomainException;

final class FormatRuleSetRegistry
{
    public const CURRENT_REVISIONS = [
        'imperio' => 'IMP-RULES-2026-08-06',
        'furia_extendido' => 'FX-RULES-2026-07-08',
    ];

    /**
     * Ruleset vigente de un formato para leer sus policies (B1, ADR-2158) donde el motor
     * sólo conoce `format_code`. Sin formato o con uno desconocido se comporta como FX.
     */
    public function forFormatCode(?string $formatCode): FormatRuleSet
    {
        $format = GameFormat::tryFrom((string) $formatCode) ?? GameFormat::FuriaExtendido;

        return $this->resolve(new RuleSetIdentity(
            $format,
            self::CURRENT_REVISIONS[$format->value] ?? self::CURRENT_REVISIONS['furia_extendido'],
            str_repeat('0', 64),
        ));
    }

    /**
     * ¿La partida de este formato recorre el motor de turno de FX (fases, ventanas, combate, daño
     * y Fase Final)? Lo usan las ramas del motor que antes comparaban `format_code` con FX
     * (ADR-2158, B3/B5). Sin formato o con uno desconocido, como FX.
     */
    public static function usesFxEngine(?string $formatCode): bool
    {
        return self::engineFamilyOf($formatCode) === GameFormat::FuriaExtendido;
    }

    /** Familia de motor del formato (ver `FormatRuleSet::engineFamily()`). */
    public static function engineFamilyOf(?string $formatCode): GameFormat
    {
        return (new self)->forFormatCode($formatCode)->engineFamily();
    }

    public function resolve(RuleSetIdentity $identity): FormatRuleSet
    {
        return match ([$identity->format, $identity->revision]) {
            [GameFormat::Imperio, 'IMP-RULES-2026-08-06'] => new ImperioRuleSet($identity),
            [GameFormat::FuriaExtendido, 'FX-RULES-2026-07-08'] => new FuriaExtendidoRuleSet($identity),
            default => throw new DomainException(
                "Unsupported ruleset revision: {$identity->format->value}/{$identity->revision}",
            ),
        };
    }
}
