<?php

namespace App\Domain\Game\Enums;

enum GameFormat: string
{
    case FuriaExtendido = 'furia_extendido';
    case Imperio = 'imperio';

    /**
     * Formatos ofrecidos para operaciones nuevas; los históricos siguen siendo válidos.
     * Imperio sólo con `eryzer.imperio.enabled` (REIMPLEMENTACION_IMPERIO.md, fase 1).
     * El primero es el formato por omisión cuando no hay mazo ni partida que lo indique.
     *
     * @return non-empty-list<self>
     */
    public static function available(): array
    {
        return config('eryzer.imperio.enabled', false)
            ? [self::FuriaExtendido, self::Imperio]
            : [self::FuriaExtendido];
    }

    /** @return non-empty-list<string> */
    public static function availableValues(): array
    {
        return array_map(fn (self $format): string => $format->value, self::available());
    }

    /** @return non-empty-list<string> Bloques de Códice de los formatos ofrecidos. */
    public static function availableSourceBlocks(): array
    {
        return array_map(fn (self $format): string => $format->sourceBlock(), self::available());
    }

    public static function isAvailable(?string $format): bool
    {
        return in_array($format, self::availableValues(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::FuriaExtendido => 'Furia Extendido',
            self::Imperio => 'Imperio',
        };
    }

    public function sourceBlock(): string
    {
        return match ($this) {
            self::FuriaExtendido => 'FX',
            self::Imperio => 'IMP',
        };
    }

    public static function fromSourceBlock(string $block): self
    {
        return match ($block) {
            'FX' => self::FuriaExtendido,
            'IMP' => self::Imperio,
            default => throw new \ValueError("Bloque '{$block}' no corresponde a ningún GameFormat."),
        };
    }

    /**
     * Nombre de variante que usa `GET /banlist?bloque=...&format=...` de
     * Códice para el ruleset activo de este formato en Eryzer -confirmado
     * con Eder 2026-09-22, no inferido (ver AGENTS.md, "Eryzer necesita
     * decidir con una fuente normativa cuál corresponde exactamente..."):
     * "Standard" calzó contra la banlist oficial "Imperio Racial" ya
     * cargada (mismas cartas/límites verificados contra una respuesta
     * real); "Racial Libre" ya es el nombre literal que usa la banlist
     * activa de Furia Extendido.
     */
    public function banlistFormat(): string
    {
        return match ($this) {
            self::Imperio => 'Standard',
            self::FuriaExtendido => 'Racial Libre',
        };
    }
}
