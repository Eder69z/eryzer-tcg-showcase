<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Rules\CombatDamageCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CombatDamageCalculatorTest extends TestCase
{
    #[DataProvider('documentedScenarios')]
    public function test_force_comparison_resolves_each_pair_and_combines_castle_damage(string $fixture): void
    {
        $scenario = json_decode(
            file_get_contents(dirname(__DIR__, 4).DIRECTORY_SEPARATOR.$fixture),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $result = (new CombatDamageCalculator)->calculate(
            $scenario['attackers'],
            $scenario['blocker_by_attacker_id'],
        );

        self::assertNotEmpty($scenario['source']['document']);
        self::assertSame($scenario['expected']['destroyed_attackers'], $result->destroyedAttackerIds);
        self::assertSame($scenario['expected']['destroyed_blockers'], $result->destroyedBlockerIds);
        self::assertSame($scenario['expected']['castle_damage_by_attacker'], $result->castleDamageByAttacker);
        self::assertSame($scenario['expected']['total_castle_damage'], $result->totalCastleDamage);
    }

    /**
     * "Trono de Conocimiento": duplica sólo el daño final que llega al
     * castillo, nunca la Fuerza usada para decidir destrucción -acá el
     * atacante bloqueado (Fuerza 3) contra un bloqueador de Fuerza 2 sigue
     * destruyendo al bloqueador igual (comparación sin duplicar), pero el
     * excedente que llega al castillo (1) se duplica a 2-.
     */
    public function test_damage_multiplier_doubles_only_the_final_castle_damage_not_the_destruction_comparison(): void
    {
        $result = (new CombatDamageCalculator)->calculate(
            [['id' => 'attacker', 'force' => 3]],
            ['attacker' => ['id' => 'blocker', 'force' => 2]],
            ['attacker' => 2],
        );

        self::assertSame([], $result->destroyedAttackerIds);
        self::assertSame(['blocker'], $result->destroyedBlockerIds);
        self::assertSame(['attacker' => 2], $result->castleDamageByAttacker);
        self::assertSame(2, $result->totalCastleDamage);
    }

    public function test_a_blocker_of_several_attackers_follows_the_judge_ruling(): void
    {
        // Benkei (fallo de juez según Eder, 01-11-2026): misma Fuerza ante cada
        // atacante, muere si la suma la iguala o supera, y sólo muere UNO de los
        // atacantes de Fuerza igual o menor (lo elige el defensor si hay varios).
        $calculator = new CombatDamageCalculator;
        $benkei = ['id' => 'benkei', 'force' => 4];

        $tie = $calculator->calculate(
            [['id' => 'a', 'force' => 2], ['id' => 'b', 'force' => 2]],
            ['a' => $benkei, 'b' => $benkei],
            castleShieldingBlockerIds: ['benkei'],
        );
        self::assertSame(['benkei'], $tie->destroyedBlockerIds);
        self::assertSame([], $tie->destroyedAttackerIds);
        self::assertSame(['benkei' => ['a', 'b']], $tie->attackerDestructionChoices);
        self::assertSame(0, $tie->totalCastleDamage);

        $mixed = $calculator->calculate(
            [['id' => 'a', 'force' => 1], ['id' => 'b', 'force' => 6]],
            ['a' => $benkei, 'b' => $benkei],
        );
        self::assertSame(['benkei'], $mixed->destroyedBlockerIds);
        self::assertSame(['a'], $mixed->destroyedAttackerIds, 'un solo candidato muere sin elegir');
        self::assertSame([], $mixed->attackerDestructionChoices);
        self::assertSame(2, $mixed->totalCastleDamage, 'sin la protección de Benkei, el exceso pasaría');

        $low = $calculator->calculate(
            [['id' => 'a', 'force' => 1], ['id' => 'b', 'force' => 2]],
            ['a' => $benkei, 'b' => $benkei],
        );
        self::assertSame([], $low->destroyedBlockerIds, 'Fuerza total 3 < 4');
        self::assertSame(['benkei' => ['a', 'b']], $low->attackerDestructionChoices);
    }

    public function test_a_repeated_blocker_must_keep_a_single_force(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new CombatDamageCalculator)->calculate(
            [['id' => 'a', 'force' => 2], ['id' => 'b', 'force' => 2]],
            ['a' => ['id' => 'same', 'force' => 1], 'b' => ['id' => 'same', 'force' => 3]],
        );
    }

    /** @return array<string, array{string}> */
    public static function documentedScenarios(): array
    {
        return [
            'Imperio DAR 5.C4.1' => ['tests/Fixtures/Rules/Imperio/combat/basic_force_comparison.json'],
            'FX DAR 7.C4.1' => ['tests/Fixtures/Rules/FuriaExtendido/combat/basic_force_comparison.json'],
        ];
    }
}
