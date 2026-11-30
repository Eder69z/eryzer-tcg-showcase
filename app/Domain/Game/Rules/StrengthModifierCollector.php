<?php

namespace App\Domain\Game\Rules;

use App\Domain\Game\Data\StrengthModifier;
use App\Domain\Game\Enums\StrengthModifierKind;

final class StrengthModifierCollector
{
    /**
     * Un efecto sin `sequence` explícito (los `temporary_effects`, que sólo
     * conocen su posición en la lista) va siempre DESPUÉS de uno que sí lo
     * trae (las habilidades continuas, con el índice dentro de su perfil).
     * Así un establecedor temporal (Laverna) reemplaza lo que aportan el Arma
     * y las continuas, y sólo los bonificadores creados después se suman
     * sobre él (DAR FX 1.F, Ejemplo 1, p.4), sin depender de un empate por id.
     * La posición se duplica para dejar un hueco entre dos efectos temporales
     * consecutivos (ver `attached_weapon` más abajo).
     *
     * Una `sequence` explícita puede valer -1: `StrengthModifier` exige una
     * secuencia >= 0, así que todas las explícitas se desplazan +1, sin cambiar
     * su orden relativo.
     */
    private const LEGACY_SEQUENCE_OFFSET = 1_000_000;

    /**
     * `final: true`: el establecedor va DESPUÉS de todo lo demás, así que la
     * Fuerza queda en su valor sin sumar Armas, bonos continuos ni temporales
     * (Maitreya y Mac Da Thó, "tienen Fuerza 1": todo 1, juez Benja vía Eder
     * 2026-11-09). Sólo la inmunidad de Kuzuryu lo descarta.
     */
    private const FINAL_SEQUENCE = 1_000_000_000_000;

    /**
     * Marca de `NO_PUEDE_MODIFICAR_FUERZA` (Kuzuryu, Eder 2026-10-29): si viene
     * para la carta, sólo se conserva la Fuerza permanente ya aplicada.
     */
    public const IMMUNITY_KIND = 'strength_immunity';

    /**
     * `attached_weapon`: el bonus continuo de un Arma equipada. Un establecedor
     * de Fuerza (`set_strength`) con `supersedes_source_instance_ids` sólo tapa
     * las Armas de esa lista (las que ya estaban equipadas cuando resolvió); un
     * Arma equipada después no está en ella y se ordena justo DESPUÉS del
     * establecedor, así que suma encima del valor fijado. Un establecedor sin
     * esa lista tapa todas las Armas.
     *
     * @param  list<array<string,mixed>>  $effects
     * @return list<StrengthModifier>
     */
    public function forCard(string $targetInstanceId, array $effects): array
    {
        $immune = false;
        foreach ($effects as $effect) {
            if (($effect['kind'] ?? null) === self::IMMUNITY_KIND
                && (string) ($effect['target_instance_id'] ?? '') === $targetInstanceId) {
                $immune = true;
                break;
            }
        }

        $entries = [];
        foreach ($effects as $index => $effect) {
            if ((string) ($effect['target_instance_id'] ?? '') !== $targetInstanceId) {
                continue;
            }
            $kind = match ((string) ($effect['kind'] ?? '')) {
                'modify_strength', 'strength_bonus' => StrengthModifierKind::Bonus,
                'set_strength' => StrengthModifierKind::Setter,
                'multiply_strength' => StrengthModifierKind::Multiplier,
                'multiply_strength_bonuses' => StrengthModifierKind::BonusMultiplier,
                'permanent_strength' => StrengthModifierKind::PermanentBase,
                default => null,
            };
            if ($immune) {
                $permanent = $kind === StrengthModifierKind::PermanentBase
                    || ($kind === StrengthModifierKind::Bonus && ($effect['expires'] ?? null) === 'permanent');
                if (! $permanent) {
                    continue;
                }
                $kind = StrengthModifierKind::PermanentBase;
            }
            if ($kind === null || ! is_int($effect['value'] ?? null)) {
                continue;
            }

            $entries[] = [
                'effect' => $effect,
                'kind' => $kind,
                'index' => $index,
                'sequence' => match (true) {
                    ($effect['final'] ?? false) === true => self::FINAL_SEQUENCE + $index,
                    isset($effect['sequence']) => max(-1, (int) $effect['sequence']) + 1,
                    default => self::LEGACY_SEQUENCE_OFFSET + 2 * $index,
                },
            ];
        }

        $entries = $this->withoutGainsAfterLock($entries);

        $modifiers = [];
        foreach ($entries as $entry) {
            $effect = $entry['effect'];
            $sequence = $entry['sequence'];
            if ($entry['kind'] === StrengthModifierKind::Bonus && ($effect['attached_weapon'] ?? false) === true) {
                $sequence = $this->afterEarlierSetters($entries, (string) ($effect['source_instance_id'] ?? ''), $sequence);
            }

            $modifiers[] = new StrengthModifier(
                id: (string) ($effect['id'] ?? 'legacy-strength-'.$entry['index']),
                kind: $entry['kind'],
                value: (int) $effect['value'],
                sequence: $sequence,
                sourceInstanceId: (string) ($effect['source_instance_id'] ?? 'legacy-source'),
            );
        }

        return $modifiers;
    }

    /**
     * `NO_PUEDE_GANAR_FUERZA` (Carga de Caballería, "tienen Fuerza 3 y no pueden ganar
     * Fuerza por el turno", Eder 14-11-2026): un establecedor con `blocks_later_gains`
     * tapa lo anterior como cualquier establecedor (DAR FX 1.F p.4) y, de lo que viene
     * después, sólo deja pasar las pérdidas: se descartan los bonificadores positivos
     * (también Armas equipadas después), los multiplicadores mayores que 1 y los
     * establecedores de un valor mayor al fijado.
     *
     * @param  list<array<string,mixed>>  $entries
     * @return list<array<string,mixed>>
     */
    private function withoutGainsAfterLock(array $entries): array
    {
        $lockSequence = null;
        $lockValue = null;
        foreach ($entries as $entry) {
            if ($entry['kind'] === StrengthModifierKind::Setter
                && ($entry['effect']['blocks_later_gains'] ?? false) === true
                && ($lockSequence === null || $entry['sequence'] > $lockSequence)) {
                $lockSequence = $entry['sequence'];
                $lockValue = (int) $entry['effect']['value'];
            }
        }
        if ($lockSequence === null) {
            return $entries;
        }

        return array_values(array_filter($entries, function (array $entry) use ($entries, $lockSequence, $lockValue): bool {
            $sequence = $entry['sequence'];
            if ($entry['kind'] === StrengthModifierKind::Bonus && ($entry['effect']['attached_weapon'] ?? false) === true) {
                $sequence = $this->afterEarlierSetters($entries, (string) ($entry['effect']['source_instance_id'] ?? ''), $sequence);
            }
            if ($sequence <= $lockSequence) {
                return true;
            }
            $value = (int) $entry['effect']['value'];

            return match ($entry['kind']) {
                StrengthModifierKind::Bonus => $value <= 0,
                StrengthModifierKind::Multiplier, StrengthModifierKind::BonusMultiplier => $value <= 1,
                StrengthModifierKind::Setter => $value <= $lockValue,
                default => true,
            };
        }));
    }

    /**
     * Posición de un Arma equipada respecto de los establecedores: justo
     * después del último que se creó antes de equiparla (no la lista en
     * `supersedes_source_instance_ids`).
     *
     * @param  list<array<string,mixed>>  $entries
     */
    private function afterEarlierSetters(array $entries, string $weaponId, int $sequence): int
    {
        foreach ($entries as $entry) {
            if ($entry['kind'] !== StrengthModifierKind::Setter) {
                continue;
            }
            $superseded = $entry['effect']['supersedes_source_instance_ids'] ?? null;
            if (is_array($superseded) && ! in_array($weaponId, array_map('strval', $superseded), true)) {
                $sequence = max($sequence, $entry['sequence'] + 1);
            }
        }

        return $sequence;
    }
}
