<?php

namespace Tests\Unit\Domain\Game;

use App\Domain\Game\Effects\EffectDefinitionValidator;
use Tests\TestCase;

final class EffectDefinitionValidatorTest extends TestCase
{
    public function test_test_only_fixtures_are_valid_and_hash_is_deterministic(): void
    {
        $validator = app(EffectDefinitionValidator::class);
        foreach (glob(resource_path('game-effects/test-fixtures/*.json')) ?: [] as $file) {
            $definition = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([], $validator->validate($definition), basename($file));
            self::assertSame($validator->hash($definition), $validator->hash($definition));
        }
    }

    public function test_schema_rejects_unknown_code_unsafe_identity_zone_choice_and_orientation(): void
    {
        $validator = app(EffectDefinitionValidator::class);
        $definition = json_decode(file_get_contents(resource_path('game-effects/test-fixtures/synthetic-draw-v1.json')), true, flags: JSON_THROW_ON_ERROR);
        $definition['unexpected'] = true;
        $definition['source']['type'] = 'documented';
        $definition['operations'] = [
            ['opcode' => 'eval'],
            ['opcode' => 'move_card', 'target' => 'choice:missing', 'to_zone' => 'internet'],
            ['opcode' => 'set_orientation', 'value' => 'upside_down'],
        ];
        $errors = $validator->validate($definition);
        foreach (['unknown_root_field:unexpected', 'production_identity_requires_external_id_or_master_slug', 'unknown_opcode', 'invalid_zone', 'unknown_choice_target', 'invalid_orientation'] as $error) {
            self::assertContains($error, $errors);
        }
    }

    public function test_compiled_trigger_requires_explicit_source_zones_and_optionality(): void
    {
        $validator = app(EffectDefinitionValidator::class);
        $definition = json_decode(file_get_contents(
            resource_path('game-effects/test-fixtures/synthetic-draw-v1.json'),
        ), true, flags: JSON_THROW_ON_ERROR);
        $definition['trigger'] = ['type' => 'enters_play'];

        self::assertContains('compiled_trigger_requires_valid_source_zones', $validator->validate($definition));
        self::assertContains('compiled_trigger_requires_optional_flag', $validator->validate($definition));

        $definition['trigger']['source_zones'] = ['internet'];
        $definition['trigger']['optional'] = 'no';
        self::assertContains('compiled_trigger_requires_valid_source_zones', $validator->validate($definition));
        self::assertContains('compiled_trigger_requires_optional_flag', $validator->validate($definition));
    }

    public function test_blocked_attacker_scope_is_only_valid_on_a_declared_blocker_trigger(): void
    {
        $validator = app(EffectDefinitionValidator::class);
        $definition = json_decode(file_get_contents(
            resource_path('game-effects/furia-extendido-v1/campeon-chatria-fx-blocked-v1.json'),
        ), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], $validator->validate($definition));

        $definition['trigger']['type'] = 'declared_attacker';
        self::assertContains('blocked_attacker_scope_requires_declared_blocker', $validator->validate($definition));

        $definition['trigger']['type'] = 'declared_blocker';
        $definition['trigger']['source_scope'] = 'everyone';
        self::assertContains('invalid_trigger_source_scope', $validator->validate($definition));
    }

    public function test_source_hash_and_opcode_manifest_must_match_the_definition(): void
    {
        $validator = app(EffectDefinitionValidator::class);
        $definition = json_decode(file_get_contents(
            resource_path('game-effects/test-fixtures/synthetic-choice-move-v1.json'),
        ), true, flags: JSON_THROW_ON_ERROR);
        $definition['source']['hash'] = 'not-a-checksum';
        $definition['compatibility']['required_opcodes'] = ['draw_cards'];

        $errors = $validator->validate($definition);
        self::assertContains('invalid_source_hash', $errors);
        self::assertContains('required_opcodes_mismatch', $errors);
    }

    public function test_fruto_sagrado_is_identified_by_master_slug_without_an_external_id(): void
    {
        $validator = app(EffectDefinitionValidator::class);
        $definition = json_decode(file_get_contents(
            resource_path('game-effects/furia-extendido-v1/fruto-sagrado-fx-enter-v1.json'),
        ), true, flags: JSON_THROW_ON_ERROR);
        $choices = collect($definition['choices'])->keyBy('key');

        self::assertSame([], $validator->validate($definition));
        self::assertSame('fruto-sagrado-fx', $definition['identity']['master_slug']);
        self::assertArrayNotHasKey('external_id', $definition['identity']);
        self::assertSame('furia_extendido', $definition['identity']['format']);
        self::assertSame('resolution', $definition['trigger']['choice_timing']);
        self::assertSame(['gold_reserve', 'paid_gold'], $definition['trigger']['source_zones']);
        // Una única elección reparte las cartas miradas entre Tope y Fondo: no hay segundo paso.
        self::assertSame(['arrangement'], $choices->keys()->all());
        self::assertSame('castle_top_bottom', $choices->get('arrangement')['arrangement']);
        self::assertSame(2, $choices->get('arrangement')['query']['top_count']);
        self::assertArrayNotHasKey('skip_unless', $choices->get('arrangement'));
        self::assertSame('arrangement', $definition['operations'][0]['arrangement_choice']);
        self::assertSame(
            'Cuando entra en juego, mira las dos primeras cartas de tu Castillo. Puedes poner cualquier cantidad de esas cartas en el fondo de tu Castillo.',
            $definition['source']['card_text'],
        );
    }
}
