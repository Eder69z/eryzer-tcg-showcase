<?php

namespace App\Domain\Game\Rules;

final class ImperioTurnStructure
{
    public const ENGINE_VERSION = 'motor-v1';

    public const RULES_REVISION = 'imperio-dar-abril-2026-bootstrap';

    public const DAR_SOURCE = 'https://blog.myl.cl/dar-agosto-2025-imperio/';

    public const BASIC_RULES_SOURCE = 'https://blog.myl.cl/primeros-pasos-en-myl-manual-de-juego-basico/';

    /**
     * Resolve the most precise window currently represented by persisted state.
     *
     * The assisted board still stores Batalla Mitológica as one coarse phase. In
     * that case the engine deliberately returns BATTLE_UNRESOLVED rather than
     * inventing attack, block, talisman-war or damage priority.
     *
     * @param  array<string, mixed>  $state
     * @return array{code:string,label:string,phase:string,step:?string,automatable:bool,source:array<string,mixed>}
     */
    public static function current(array $state): array
    {
        $phase = (string) ($state['phase_code'] ?? 'unknown');
        $step = isset($state['step_code']) ? (string) $state['step_code'] : null;
        $window = match ([$phase, $step]) {
            ['agrupacion', null], ['agrupacion', 'main'] => TurnWindow::AGRUPACION_MAIN,
            ['vigilia', null], ['vigilia', 'main'] => TurnWindow::VIGILIA_MAIN,
            ['vigilia', 'cierre'] => TurnWindow::VIGILIA_CLOSING,
            ['batalla_mitologica', 'declaracion_ataque'] => TurnWindow::ATTACK_DECLARATION,
            ['batalla_mitologica', 'declaracion_bloqueo'] => TurnWindow::BLOCK_DECLARATION,
            ['batalla_mitologica', 'guerra_talismanes'] => TurnWindow::TALISMAN_WAR_PRIORITY,
            ['batalla_mitologica', 'asignacion_dano'] => TurnWindow::DAMAGE_ASSIGNMENT,
            ['batalla_mitologica', null] => TurnWindow::BATTLE_UNRESOLVED,
            ['final', null], ['final', 'main'] => TurnWindow::FINAL_MAIN,
            default => TurnWindow::UNKNOWN,
        };

        return [
            'code' => $window->value,
            'label' => $window->label(),
            'phase' => $phase,
            'step' => $step,
            'automatable' => ! in_array($window, [TurnWindow::BATTLE_UNRESOLVED, TurnWindow::UNKNOWN], true),
            'source' => [
                'rules_revision' => self::RULES_REVISION,
                'dar' => self::DAR_SOURCE,
                'basic_rules' => self::BASIC_RULES_SOURCE,
                'page_status' => 'pending_pdf_page_verification',
            ],
        ];
    }

    /**
     * @return array<int, array{code:string,label:string,parent:string,implemented:bool}>
     */
    public static function catalog(): array
    {
        return [
            ['code' => TurnWindow::AGRUPACION_MAIN->value, 'label' => TurnWindow::AGRUPACION_MAIN->label(), 'parent' => 'agrupacion', 'implemented' => true],
            ['code' => TurnWindow::VIGILIA_MAIN->value, 'label' => TurnWindow::VIGILIA_MAIN->label(), 'parent' => 'vigilia', 'implemented' => true],
            ['code' => TurnWindow::VIGILIA_CLOSING->value, 'label' => TurnWindow::VIGILIA_CLOSING->label(), 'parent' => 'vigilia', 'implemented' => true],
            ['code' => TurnWindow::ATTACK_DECLARATION->value, 'label' => TurnWindow::ATTACK_DECLARATION->label(), 'parent' => 'batalla_mitologica', 'implemented' => false],
            ['code' => TurnWindow::BLOCK_DECLARATION->value, 'label' => TurnWindow::BLOCK_DECLARATION->label(), 'parent' => 'batalla_mitologica', 'implemented' => false],
            ['code' => TurnWindow::TALISMAN_WAR_PRIORITY->value, 'label' => TurnWindow::TALISMAN_WAR_PRIORITY->label(), 'parent' => 'batalla_mitologica', 'implemented' => false],
            ['code' => TurnWindow::DAMAGE_ASSIGNMENT->value, 'label' => TurnWindow::DAMAGE_ASSIGNMENT->label(), 'parent' => 'batalla_mitologica', 'implemented' => false],
            ['code' => TurnWindow::FINAL_MAIN->value, 'label' => TurnWindow::FINAL_MAIN->label(), 'parent' => 'final', 'implemented' => true],
        ];
    }
}
