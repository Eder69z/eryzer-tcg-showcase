<?php

namespace App\Domain\Ery;

/**
 * Modelo de valor de Ery (ADR-1170, v2 en ADR-1172): probabilidad de ganar desde una mesa.
 *
 * Regresión logística entrenada en local (`scripts/development/ery_train_value.py`).
 * Las características se calculan igual que en Python (`numeric`, `card_counts`,
 * `featurize`); `checks` en el JSON del modelo lo comprueba (EryValueModelTest).
 *
 * La mesa tiene la forma de `EryDatasetExporter::state` (esquema 2): turn, active, stack,
 * self{hand: list<[tipo, coste, carta]>, castle, gold_reserve, paid_gold, cemetery,
 * banishment, cemetery_allies, banished_allies, in_play: list<[tipo, carta, coste, Fuerza,
 * atacando, (uid)]>}, rival{lo mismo, con hand como cantidad}.
 */
final class EryValueModel
{
    private const SCALES = [
        'castle' => 50, 'free_gold' => 10, 'gold' => 10, 'allies' => 8, 'strength' => 20, 'max_strength' => 10, 'attacking' => 8,
        'cemetery' => 30, 'banished' => 20, 'cem_allies' => 15, 'ban_allies' => 10, 'weapons' => 4, 'totems' => 4, 'talismans' => 4,
    ];

    /** @var array<string, true> */
    private readonly array $vocabulary;

    /**
     * @param  array<string, float>  $weights
     * @param  list<string>  $vocabulary
     */
    public function __construct(
        private readonly array $weights,
        private readonly float $bias,
        array $vocabulary = [],
        public readonly bool $active = false,
        public readonly string $version = 'value',
    ) {
        $this->vocabulary = array_fill_keys(array_map('strval', $vocabulary), true);
    }

    /** @param array<string, mixed> $model JSON del entrenador */
    public static function fromArray(array $model): self
    {
        if ((int) ($model['schema'] ?? 0) !== 2) {
            throw new \InvalidArgumentException('El modelo de Ery es de otro esquema.');
        }

        return new self(
            array_map('floatval', (array) ($model['weights'] ?? [])),
            (float) ($model['bias'] ?? 0.0),
            (array) ($model['vocabulary'] ?? []),
            (bool) ($model['active'] ?? false),
            (string) ($model['kind'] ?? 'value').':'.(string) ($model['data_digest'] ?? ''),
        );
    }

    /** Probabilidad (0-1) de que gane quien ve esta mesa como `self`. */
    public function winProbability(array $state): float
    {
        $z = $this->bias;
        foreach ($this->featurize($state) as $name => $value) {
            $z += ($this->weights[$name] ?? 0.0) * $value;
        }

        return 1.0 / (1.0 + exp(-max(-30.0, min(30.0, $z))));
    }

    /** @return array<string, float> mismas fórmulas que `featurize` en Python */
    public function featurize(array $state): array
    {
        $values = self::numeric($state);
        foreach (self::cardCounts($state) as $key => $count) {
            if (isset($this->vocabulary[$key])) {
                $values[$key] = $count / 3;
            }
        }

        return $values;
    }

    /** @return array<string, float> */
    public static function numeric(array $state): array
    {
        $s = (array) $state['self'];
        $r = (array) $state['rival'];
        $a = self::side($s);
        $b = self::side($r);
        $hand = (array) $s['hand'];
        $kinds = array_count_values(array_map(fn (array $c): string => (string) $c[0], $hand));
        $rivalHand = (int) $r['hand'];
        $turn = (int) $state['turn'];
        $values = [
            'turn' => $turn / 20, 'active' => (float) (bool) $state['active'], 'stack' => min((int) $state['stack'], 5) / 5,
            'early' => (float) ($turn <= 4), 'late' => (float) ($turn >= 12),
            'self_hand' => count($hand) / 10, 'rival_hand' => $rivalHand / 10, 'hand_diff' => (count($hand) - $rivalHand) / 10,
            'self_hand_allies' => ($kinds['ally'] ?? 0) / 8, 'self_hand_talismans' => ($kinds['talisman'] ?? 0) / 8,
            'self_hand_gold' => ($kinds['gold'] ?? 0) / 8, 'self_hand_weapons' => ($kinds['weapon'] ?? 0) / 8,
            'self_hand_totems' => ($kinds['totem'] ?? 0) / 8,
            'self_hand_avg_cost' => $hand === [] ? 0.0 : array_sum(array_map(fn (array $c): int => (int) $c[1], $hand)) / count($hand) / 5,
        ];
        foreach (self::SCALES as $key => $scale) {
            $values['self_'.$key] = $a[$key] / $scale;
            $values['rival_'.$key] = $b[$key] / $scale;
            $values[$key.'_diff'] = ($a[$key] - $b[$key]) / $scale;
        }

        return array_map('floatval', $values);
    }

    /** @return array<string, int> */
    private static function side(array $d): array
    {
        $inPlay = (array) $d['in_play'];
        $allies = array_values(array_filter($inPlay, fn (array $c): bool => $c[0] === 'ally'));
        $strengths = array_map(fn (array $c): int => (int) $c[3], $allies);
        $kinds = array_count_values(array_map(fn (array $c): string => (string) $c[0], $inPlay));

        return [
            'castle' => (int) $d['castle'], 'free_gold' => (int) $d['gold_reserve'], 'gold' => (int) $d['gold_reserve'] + (int) $d['paid_gold'],
            'allies' => count($allies), 'strength' => array_sum($strengths), 'max_strength' => $strengths === [] ? 0 : max($strengths),
            'attacking' => count(array_filter($allies, fn (array $c): bool => (bool) $c[4])),
            'cemetery' => (int) $d['cemetery'], 'banished' => (int) $d['banishment'],
            'cem_allies' => (int) $d['cemetery_allies'], 'ban_allies' => (int) $d['banished_allies'],
            'weapons' => $kinds['weapon'] ?? 0, 'totems' => $kinds['totem'] ?? 0, 'talismans' => $kinds['talisman'] ?? 0,
        ];
    }

    /** @return array<string, int> */
    private static function cardCounts(array $state): array
    {
        $counts = [];
        foreach ((array) $state['self']['in_play'] as $c) {
            $counts['self_play:'.$c[1]] = ($counts['self_play:'.$c[1]] ?? 0) + 1;
        }
        foreach ((array) $state['rival']['in_play'] as $c) {
            $counts['rival_play:'.$c[1]] = ($counts['rival_play:'.$c[1]] ?? 0) + 1;
        }
        foreach ((array) $state['self']['hand'] as $c) {
            $counts['self_hand:'.$c[2]] = ($counts['self_hand:'.$c[2]] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Elige cómo atacar imaginando cada plan (ADR-1170): el rival bloquea lo mejor que puede
     * (`EryHeuristic::clash`), el daño pasa del Castillo al Cementerio rival, los Aliados
     * propios vencidos van al Cementerio, y en el turno siguiente el rival ataca con todos sus
     * Aliados contra los que se quedaron defendiendo (`unstoppableDamage`). Gana el plan con
     * más probabilidad de ganar; vaciar el Castillo rival vale 1. Si ninguno supera al plan de
     * la heurística por `MARGIN`, se queda el de la heurística.
     *
     * @param  array<string, mixed>  $state  mesa actual (los en juego propios llevan su uid al final)
     * @param  list<array<string,mixed>>  $candidates  atacantes posibles (uid, strength, unblockable)
     * @param  list<int>  $rivalBlockers  Fuerzas de los defensores rivales
     * @param  list<array<string,mixed>>  $rivalAttackers  Aliados rivales que atacarían el turno siguiente
     * @param  list<array<string,mixed>>  $ownStayers  Aliados propios que no pueden atacar (defienden igual)
     * @param  list<string>  $heuristicPlan
     * @return array{plan: list<string>, value: float, heuristic_value: float}
     */
    public function bestAttack(array $state, array $candidates, array $rivalBlockers, array $rivalAttackers, array $ownStayers, array $heuristicPlan, int $attackLimit = -1): array
    {
        usort($candidates, fn (array $a, array $b): int => (int) ($b['strength'] ?? 0) <=> (int) ($a['strength'] ?? 0));
        $heuristicPlan = array_values(array_map('strval', $heuristicPlan));
        $plans = [[]];
        $max = $attackLimit >= 0 ? min($attackLimit, count($candidates)) : count($candidates);
        for ($n = 1; $n <= $max; $n++) {
            $plans[] = array_map(fn (array $c): string => (string) $c['uid'], array_slice($candidates, 0, $n));
        }

        $heuristicValue = $this->planValue($state, $candidates, $heuristicPlan, $rivalBlockers, $rivalAttackers, $ownStayers);
        $best = ['plan' => $heuristicPlan, 'value' => $heuristicValue];
        foreach ($plans as $plan) {
            $value = $this->planValue($state, $candidates, $plan, $rivalBlockers, $rivalAttackers, $ownStayers);
            if ($value > $best['value'] + ($best['plan'] === $heuristicPlan ? self::MARGIN : 0.0)) {
                $best = ['plan' => $plan, 'value' => $value];
            }
        }

        return $best + ['heuristic_value' => $heuristicValue];
    }

    /** Mejora mínima sobre el plan de la heurística para cambiarlo (el modelo tiene ruido). */
    public const MARGIN = 0.02;

    private function planValue(array $state, array $candidates, array $plan, array $rivalBlockers, array $rivalAttackers, array $ownStayers): float
    {
        $sent = array_values(array_filter($candidates, fn (array $c): bool => in_array((string) $c['uid'], $plan, true)));
        $home = array_values(array_filter($candidates, fn (array $c): bool => ! in_array((string) $c['uid'], $plan, true)));
        rsort($rivalBlockers);
        $clash = EryHeuristic::clash($sent, $rivalBlockers);
        $rivalCastle = (int) $state['rival']['castle'];
        if ($rivalCastle > 0 && $clash['through'] >= $rivalCastle) {
            return 1.0;
        }

        // Los vencidos al bloquearlos son los más débiles de los enviados (como `clash`).
        $weakestFirst = $sent;
        usort($weakestFirst, fn (array $a, array $b): int => (int) ($a['strength'] ?? 0) <=> (int) ($b['strength'] ?? 0));
        $lostIds = array_map(fn (array $c): string => (string) $c['uid'], array_slice($weakestFirst, 0, $clash['lost']));
        $sentIds = array_map(fn (array $c): string => (string) $c['uid'], $sent);

        $next = $state;
        $next['rival']['castle'] = $rivalCastle - $clash['through'];
        $next['rival']['cemetery'] = (int) $next['rival']['cemetery'] + $clash['through'];
        $next['self']['in_play'] = array_values(array_map(
            fn (array $c): array => in_array((string) ($c[5] ?? ''), $sentIds, true) ? [$c[0], $c[1], $c[2], $c[3], true, $c[5]] : $c,
            array_filter((array) $state['self']['in_play'], fn (array $c): bool => ! in_array((string) ($c[5] ?? ''), $lostIds, true)),
        ));
        $next['self']['cemetery'] = (int) $next['self']['cemetery'] + count($lostIds);
        $next['self']['cemetery_allies'] = (int) $next['self']['cemetery_allies'] + count($lostIds);

        // Turno rival: ataca con todo contra los que defienden (no los que atacaron).
        $defenders = array_map(fn (array $c): int => (int) ($c['strength'] ?? 0), [...$home, ...$ownStayers]);
        $attackers = $rivalAttackers;
        usort($attackers, fn (array $a, array $b): int => (int) ($b['strength'] ?? 0) <=> (int) ($a['strength'] ?? 0));
        $counter = EryHeuristic::unstoppableDamage($attackers, count($defenders), $defenders);
        $ownCastle = (int) $state['self']['castle'];
        if ($ownCastle > 0 && $counter >= $ownCastle) {
            return 0.0;
        }
        $next['self']['castle'] = $ownCastle - $counter;
        $next['self']['cemetery'] = (int) $next['self']['cemetery'] + $counter;
        // Vuelve su turno: los Aliados ya no están atacando.
        $next['self']['in_play'] = array_map(fn (array $c): array => [$c[0], $c[1], $c[2], $c[3], false, $c[5] ?? null], $next['self']['in_play']);
        $next['turn'] = (int) $state['turn'] + 2;
        $next['active'] = true;
        $next['stack'] = 0;

        return $this->winProbability($next);
    }
}
