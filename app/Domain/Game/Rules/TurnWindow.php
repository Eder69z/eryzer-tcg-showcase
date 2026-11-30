<?php

namespace App\Domain\Game\Rules;

enum TurnWindow: string
{
    case AGRUPACION_MAIN = 'agrupacion.main';
    case VIGILIA_MAIN = 'vigilia.main';
    case VIGILIA_CLOSING = 'vigilia.cierre';
    case ATTACK_DECLARATION = 'batalla_mitologica.declaracion_ataque';
    case BLOCK_DECLARATION = 'batalla_mitologica.declaracion_bloqueo';
    case TALISMAN_WAR_PRIORITY = 'batalla_mitologica.guerra_talismanes.prioridad';
    case DAMAGE_ASSIGNMENT = 'batalla_mitologica.asignacion_dano';
    case BATTLE_UNRESOLVED = 'batalla_mitologica.paso_no_registrado';
    case FINAL_MAIN = 'final.main';
    case UNKNOWN = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::AGRUPACION_MAIN => 'Agrupación',
            self::VIGILIA_MAIN => 'Vigilia',
            self::VIGILIA_CLOSING => 'Cierre de Vigilia',
            self::ATTACK_DECLARATION => 'Declaración de Ataque',
            self::BLOCK_DECLARATION => 'Declaración de Bloqueo',
            self::TALISMAN_WAR_PRIORITY => 'Guerra de Talismanes - prioridad',
            self::DAMAGE_ASSIGNMENT => 'Asignación de Daño',
            self::BATTLE_UNRESOLVED => 'Batalla Mitológica - paso aún no registrado',
            self::FINAL_MAIN => 'Fase Final',
            self::UNKNOWN => 'Ventana desconocida',
        };
    }
}
