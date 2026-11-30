<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Data\CanonicalGameEvent;
use App\Domain\Game\Data\TriggerDefinition;
use App\Domain\Game\Enums\CanonicalEventType;
use App\Domain\Game\Rules\TriggerCollector;
use PHPUnit\Framework\TestCase;

final class TriggerCollectorTest extends TestCase
{
    public function test_collects_a_deterministic_instance_without_executing_the_trigger(): void
    {
        $definition = $this->definition(CanonicalEventType::CardEnteredPlay, ['defense_line']);
        $event = $this->event(CanonicalEventType::CardEnteredPlay);
        $sources = [[
            'instance_id' => 'source-1',
            'controller_player_id' => 'player-1',
            'zone' => 'defense_line',
            'definitions' => [$definition],
        ]];

        $first = (new TriggerCollector)->collect($event, $sources);
        $second = (new TriggerCollector)->collect($event, $sources);

        self::assertCount(1, $first);
        self::assertSame($first[0]->id, $second[0]->id);
        self::assertSame($event, $first[0]->triggeringEvent);
        self::assertSame(12, $first[0]->sourceStateVersion);
    }

    public function test_wrong_event_or_source_zone_does_not_create_a_trigger(): void
    {
        $definition = $this->definition(CanonicalEventType::CardDestroyed, ['defense_line']);
        $sources = [[
            'instance_id' => 'source-1',
            'controller_player_id' => 'player-1',
            'zone' => 'cemetery',
            'definitions' => [$definition],
        ]];

        self::assertSame([], (new TriggerCollector)->collect(
            $this->event(CanonicalEventType::CardMovedZone),
            $sources,
        ));
        self::assertSame([], (new TriggerCollector)->collect(
            $this->event(CanonicalEventType::CardDestroyed),
            $sources,
        ));
    }

    public function test_source_scoped_event_only_triggers_the_card_that_caused_it(): void
    {
        $definition = $this->definition(CanonicalEventType::CombatDamageDealt, ['attack_line']);
        $sources = collect(['source-1', 'source-2'])->map(fn (string $id): array => [
            'instance_id' => $id,
            'controller_player_id' => 'player-1',
            'zone' => 'attack_line',
            'definitions' => [$definition],
        ])->all();
        $event = new CanonicalGameEvent(
            'damage-action', 'player-1', CanonicalEventType::CombatDamageDealt, 12, 'source-2',
        );

        $collected = (new TriggerCollector)->collect($event, $sources);

        self::assertCount(1, $collected);
        self::assertSame('source-2', $collected[0]->sourceInstanceId);
    }

    public function test_event_requirements_filter_a_gold_payment_by_played_card_type(): void
    {
        $definition = new TriggerDefinition(
            id: 'test.gold-paid',
            eventType: CanonicalEventType::GoldPaid,
            sourceZones: ['paid_gold'],
            optional: false,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('b', 64),
            eventRequirements: ['paid_for_card_type' => ['Aliado']],
        );
        $sources = [[
            'instance_id' => 'gold-1', 'controller_player_id' => 'player-1',
            'zone' => 'paid_gold', 'definitions' => [$definition],
        ]];
        $allyPayment = new CanonicalGameEvent(
            'pay-ally', 'player-1', CanonicalEventType::GoldPaid, 12, 'gold-1',
            ['paid_for_card_type' => 'Aliado'],
        );
        $totemPayment = new CanonicalGameEvent(
            'pay-totem', 'player-1', CanonicalEventType::GoldPaid, 12, 'gold-1',
            ['paid_for_card_type' => 'Tótem'],
        );

        self::assertCount(1, (new TriggerCollector)->collect($allyPayment, $sources));
        self::assertSame([], (new TriggerCollector)->collect($totemPayment, $sources));
    }

    public function test_don_de_amma_collects_only_the_opponents_second_gold_put(): void
    {
        $definition = new TriggerDefinition(
            id: 'imperio.166_041.opponent_second_gold_put',
            eventType: CanonicalEventType::GoldPut,
            sourceZones: ['hand', 'cemetery'],
            optional: true,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('c', 64),
            eventRequirements: ['actor_is_opponent' => [true], 'gold_put_ordinal' => [2]],
        );
        $sources = [[
            'instance_id' => 'don-1', 'controller_player_id' => 'player-1',
            'zone' => 'hand', 'definitions' => [$definition],
        ]];

        $opponentSecond = new CanonicalGameEvent(
            'put-2', 'player-2', CanonicalEventType::GoldPut, 12, 'gold-2',
            ['gold_put_ordinal' => 2],
        );
        $opponentFirst = new CanonicalGameEvent(
            'put-1', 'player-2', CanonicalEventType::GoldPut, 11, 'gold-1',
            ['gold_put_ordinal' => 1],
        );
        $ownSecond = new CanonicalGameEvent(
            'own-put-2', 'player-1', CanonicalEventType::GoldPut, 12, 'gold-own',
            ['gold_put_ordinal' => 2],
        );

        self::assertCount(1, (new TriggerCollector)->collect($opponentSecond, $sources));
        self::assertSame([], (new TriggerCollector)->collect($opponentFirst, $sources));
        self::assertSame([], (new TriggerCollector)->collect($ownSecond, $sources));
    }

    public function test_dante_reacts_to_another_controlled_ally_attacking_alone_once_per_turn_among_copies(): void
    {
        $definition = new TriggerDefinition(
            id: 'fx.dante-fx.attack_alone_destroy',
            eventType: CanonicalEventType::AttackerDeclared,
            sourceZones: ['defense_line', 'attack_line'],
            optional: false,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('d', 64),
            eventRequirements: ['actor_is_opponent' => [false], 'declared_attacker_count' => [1]],
            reactsToControlledAllies: true,
            oncePerTurnAbilityId: 'fx.dante-fx.alone_destroy',
        );
        $sources = collect(['dante-1', 'dante-2'])->map(fn (string $id): array => [
            'instance_id' => $id, 'controller_player_id' => 'player-1',
            'zone' => 'defense_line', 'definitions' => [$definition],
        ])->push([
            'instance_id' => 'rival-dante', 'controller_player_id' => 'player-2',
            'zone' => 'defense_line', 'definitions' => [$definition],
        ])->all();
        $alone = new CanonicalGameEvent(
            'attack', 'player-1', CanonicalEventType::AttackerDeclared, 12, 'ally-1',
            ['declared_attacker_count' => 1],
        );
        $pair = new CanonicalGameEvent(
            'attack-2', 'player-1', CanonicalEventType::AttackerDeclared, 12, 'ally-1',
            ['declared_attacker_count' => 2],
        );

        $collected = (new TriggerCollector)->collect($alone, $sources);

        self::assertCount(1, $collected, 'una sola copia por jugador; el Dante rival no reacciona al ataque ajeno');
        self::assertSame('dante-1', $collected[0]->sourceInstanceId);
        self::assertSame('fx.dante-fx.alone_destroy', $collected[0]->oncePerTurnAbilityId);
        self::assertSame([], (new TriggerCollector)->collect($pair, $sources), 'con dos atacantes no es "solo"');
    }

    public function test_fu_manchu_reacts_to_another_own_ally_put_in_its_controllers_destierro_and_never_to_itself(): void
    {
        $definition = new TriggerDefinition(
            id: 'fx.fu-manchu-fx.banished_ally_hand_or_banish',
            eventType: CanonicalEventType::CardBanished,
            sourceZones: ['defense_line', 'attack_line'],
            optional: true,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('f', 64),
            eventRequirements: ['owner_is_controller' => [true], 'is_ally' => [true]],
            reactsToControlledAllies: true,
            excludesSource: true,
        );
        $sources = [
            ['instance_id' => 'fu-1', 'controller_player_id' => 'player-1', 'zone' => 'defense_line', 'definitions' => [$definition]],
            ['instance_id' => 'fu-rival', 'controller_player_id' => 'player-2', 'zone' => 'defense_line', 'definitions' => [$definition]],
            ['instance_id' => 'fu-in-hand', 'controller_player_id' => 'player-1', 'zone' => 'hand', 'definitions' => [$definition]],
        ];
        $banish = fn (string $cardId, string $owner, bool $isAlly): CanonicalGameEvent => new CanonicalGameEvent(
            'banish-'.$cardId, $owner, CanonicalEventType::CardBanished, 12, $cardId,
            ['from_zone' => 'cemetery', 'owner_player_id' => $owner, 'is_ally' => $isAlly],
        );

        $collected = (new TriggerCollector)->collect($banish('ally-1', 'player-1', true), $sources);
        self::assertCount(1, $collected, 'sólo la copia en juego del dueño del Aliado');
        self::assertSame('fu-1', $collected[0]->sourceInstanceId);

        self::assertSame([], (new TriggerCollector)->collect($banish('fu-1', 'player-1', true), $sources), 'nunca por sí mismo ("otro Aliado")');
        self::assertSame([], (new TriggerCollector)->collect($banish('talisman', 'player-1', false), $sources), 'sólo Aliados');
        $rival = (new TriggerCollector)->collect($banish('rival-ally', 'player-2', true), $sources);
        self::assertSame(['fu-rival'], array_map(fn ($trigger) => $trigger->sourceInstanceId, $rival), '"tu Destierro": cada controlador reacciona a sus propios Aliados');
    }

    public function test_nuevos_horizontes_reacts_from_the_cemetery_to_damage_by_any_ally_of_its_own_controller_only(): void
    {
        $definition = new TriggerDefinition(
            id: 'fx.nuevos-horizontes-fx.recur_on_ally_damage',
            eventType: CanonicalEventType::DirectDamageDealt,
            sourceZones: ['cemetery'],
            optional: true,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('9', 64),
            eventRequirements: ['actor_is_controller' => [true]],
            reactsToControlledAllies: true,
        );
        $sources = [
            ['instance_id' => 'nh-1', 'controller_player_id' => 'player-1', 'zone' => 'cemetery', 'definitions' => [$definition]],
            ['instance_id' => 'nh-2', 'controller_player_id' => 'player-1', 'zone' => 'cemetery', 'definitions' => [$definition]],
            ['instance_id' => 'nh-rival', 'controller_player_id' => 'player-2', 'zone' => 'cemetery', 'definitions' => [$definition]],
            ['instance_id' => 'nh-in-hand', 'controller_player_id' => 'player-1', 'zone' => 'hand', 'definitions' => [$definition]],
        ];
        $damage = new CanonicalGameEvent('direct', 'player-1', CanonicalEventType::DirectDamageDealt, 12, 'flamel', ['cause' => 'mill']);

        $collected = (new TriggerCollector)->collect($damage, $sources);

        self::assertSame(['nh-1', 'nh-2'], array_map(fn ($trigger) => $trigger->sourceInstanceId, $collected), 'cada copia del Cementerio de quien controla al Aliado; ni la ajena ni la de la mano');
    }

    public function test_blocked_attacker_scope_triggers_the_blocked_attacker_and_not_the_blocker(): void
    {
        $definition = new TriggerDefinition(
            id: 'fx.campeon-chatria-fx.blocked_gain_strength',
            eventType: CanonicalEventType::BlockerDeclared,
            sourceZones: ['attack_line'],
            optional: false,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('e', 64),
            reactsAsBlockedAttacker: true,
        );
        $sources = collect(['chatria', 'other-attacker'])->map(fn (string $id): array => [
            'instance_id' => $id, 'controller_player_id' => 'player-1',
            'zone' => 'attack_line', 'definitions' => [$definition],
        ])->push([
            'instance_id' => 'blocker-chatria', 'controller_player_id' => 'player-2',
            'zone' => 'attack_line', 'definitions' => [$definition],
        ])->all();
        // El bloqueador (`blocker-chatria`, otra copia) origina el evento; el bloqueado es `chatria`.
        $block = new CanonicalGameEvent(
            'block', 'player-2', CanonicalEventType::BlockerDeclared, 12, 'blocker-chatria',
            ['attacker_instance_id' => 'chatria', 'blocker_instance_id' => 'blocker-chatria', 'declared_blocker_count' => 1],
        );
        $otherBlock = new CanonicalGameEvent(
            'block-2', 'player-2', CanonicalEventType::BlockerDeclared, 12, 'blocker-chatria',
            ['attacker_instance_id' => 'other-attacker', 'blocker_instance_id' => 'blocker-chatria', 'declared_blocker_count' => 1],
        );

        $collected = (new TriggerCollector)->collect($block, $sources);

        self::assertCount(1, $collected, 'sólo el atacante bloqueado dispara; ni el bloqueador ni otro atacante');
        self::assertSame('chatria', $collected[0]->sourceInstanceId);
        self::assertSame('other-attacker', (new TriggerCollector)->collect($otherBlock, $sources)[0]->sourceInstanceId);
    }

    public function test_controlled_blocked_attacker_scope_reacts_per_blocked_beast_of_its_controller_only(): void
    {
        // Each-Uisge ("Cuando un Aliado Bestia que controles sea bloqueado").
        $uisge = new TriggerDefinition(
            id: 'fx.each-uisge-fx.beast_blocked_gain_strength',
            eventType: CanonicalEventType::BlockerDeclared,
            sourceZones: ['defense_line', 'attack_line'],
            optional: false,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('f', 64),
            eventRequirements: ['attacker_race' => ['bestia']],
            reactsAsControlledBlockedAttacker: true,
        );
        // Dante ("Cuando un Aliado que controles bloquee solo"), del bando atacante.
        $dante = new TriggerDefinition(
            id: 'fx.dante-fx.block_alone',
            eventType: CanonicalEventType::BlockerDeclared,
            sourceZones: ['defense_line', 'attack_line'],
            optional: false,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('d', 64),
            reactsToControlledAllies: true,
        );
        $sources = [
            ['instance_id' => 'uisge', 'controller_player_id' => 'player-1', 'zone' => 'defense_line', 'definitions' => [$uisge]],
            ['instance_id' => 'attacker-dante', 'controller_player_id' => 'player-1', 'zone' => 'defense_line', 'definitions' => [$dante]],
            ['instance_id' => 'rival-uisge', 'controller_player_id' => 'player-2', 'zone' => 'defense_line', 'definitions' => [$uisge]],
        ];
        $event = fn (string $attacker, string $race, bool $repeat): CanonicalGameEvent => new CanonicalGameEvent(
            'block', 'player-2', CanonicalEventType::BlockerDeclared, 12, 'benkei',
            array_filter([
                'attacker_instance_id' => $attacker, 'blocker_instance_id' => 'benkei', 'declared_blocker_count' => 1,
                'attacker_controller_player_id' => 'player-1', 'attacker_race' => $race,
                'repeat_for_blocked_attacker' => $repeat ?: null,
            ], fn ($value): bool => $value !== null),
        );
        $collector = new TriggerCollector;

        $first = $collector->collect($event('beast-1', 'bestia', false), $sources);
        self::assertSame(['uisge'], array_map(fn ($trigger) => $trigger->sourceInstanceId, $first), 'ni el Dante del atacante ni el Each-Uisge del bloqueador');
        $second = $collector->collect($event('beast-2', 'bestia', true), $sources);
        self::assertSame(['uisge'], array_map(fn ($trigger) => $trigger->sourceInstanceId, $second), 'Benkei: la segunda Bestia bloqueada también dispara');
        self::assertNotSame($first[0]->id, $second[0]->id);
        self::assertSame([], $collector->collect($event('warrior', 'guerrero', false), $sources), 'sólo Bestias');
    }

    public function test_repeat_block_events_only_reach_blocked_scopes(): void
    {
        $dante = new TriggerDefinition(
            id: 'fx.dante-fx.block_alone',
            eventType: CanonicalEventType::BlockerDeclared,
            sourceZones: ['defense_line'],
            optional: false,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('d', 64),
            reactsToControlledAllies: true,
        );
        $sources = [['instance_id' => 'benkei', 'controller_player_id' => 'player-2', 'zone' => 'defense_line', 'definitions' => [$dante]]];
        $repeat = new CanonicalGameEvent(
            'block', 'player-2', CanonicalEventType::BlockerDeclared, 12, 'benkei',
            ['attacker_instance_id' => 'a-2', 'blocker_instance_id' => 'benkei', 'declared_blocker_count' => 1, 'repeat_for_blocked_attacker' => true],
        );

        self::assertSame([], (new TriggerCollector)->collect($repeat, $sources), 'Benkei bloquea una sola vez: "cuando bloquee" no se repite');
    }

    /** @param list<string> $zones */
    private function definition(CanonicalEventType $event, array $zones): TriggerDefinition
    {
        return new TriggerDefinition(
            id: 'test.trigger',
            eventType: $event,
            sourceZones: $zones,
            optional: true,
            rulesRevision: 'test-rules',
            definitionHash: str_repeat('a', 64),
        );
    }

    private function event(CanonicalEventType $type): CanonicalGameEvent
    {
        return new CanonicalGameEvent('action-1', 'player-1', $type, 12, 'source-1');
    }
}
