<?php

namespace App\Domain\Game\Data;

use App\Domain\Game\Enums\CanonicalEventType;
use InvalidArgumentException;

final readonly class TriggerDefinition
{
    /** @param list<string> $sourceZones
     * @param  array<string, list<string|int|bool>>  $eventRequirements
     * @param  bool  $reactsToControlledAllies  Dante ("Cuando un Aliado que controles ataque o bloquee solo"): el evento
     *                                          lo origina otra carta del controlador, no la fuente del disparador.
     * @param  ?string  $oncePerTurnAbilityId  "Sólo puedes utilizar la habilidad de un Dante por turno": un solo
     *                                         disparo por turno y por jugador entre todas las copias con este id.
     * @param  bool  $reactsAsBlockedAttacker  Campeón Chatria ("Cuando sea bloqueado"): el evento `BlockerDeclared` lo origina
     *                                         el bloqueador, pero la fuente del disparador es el atacante bloqueado
     *                                         (`attacker_instance_id`).
     * @param  bool  $excludesSource  Fu Manchu ("Cuando OTRO Aliado sea puesto en tu Destierro"): con `reactsToControlledAllies`,
     *                                el evento originado por la propia fuente no dispara su habilidad.
     * @param  ?string  $sharedAnnounceAbilityId  Naditu ("Sólo puedes utilizar la habilidad de una Naditu cada turno",
     *                                            opcional): un solo ofrecimiento por jugador entre todas las copias y
     *                                            eventos de una misma ventana; el uso se gasta al anunciar.
     * @param  string  $oncePerTurnScope  Pandemonium usa source_instance; las restricciones entre copias conservan controller_ability_name.
     * @param  int  $maxUsesPerTurn  Oda Nobunaga ("Hasta dos veces por turno, cuando…"): disparos por turno
     *                               permitidos bajo `oncePerTurnAbilityId`; 1 salvo que la carta diga otro número.
     * @param  bool  $reactsAsAttachedWeapon  Clava Mapuche ("Cuando el portador ataca"): el evento lo origina el
     *                                        portador, pero la fuente del disparador es el Arma unida a él.
     * @param  bool  $reactsAsControlledBlockedAttacker  Each-Uisge ("Cuando un Aliado Bestia que controles sea bloqueado"):
     *                                                   el atacante bloqueado lo controla el controlador de la fuente
     *                                                   (`attacker_controller_player_id`), ella incluida.
     */
    public function __construct(
        public string $id,
        public CanonicalEventType $eventType,
        public array $sourceZones,
        public bool $optional,
        public string $rulesRevision,
        public string $definitionHash,
        public ?string $effectDefinitionId = null,
        public ?int $effectVersionId = null,
        public array $eventRequirements = [],
        public bool $reactsToControlledAllies = false,
        public ?string $oncePerTurnAbilityId = null,
        public bool $reactsAsBlockedAttacker = false,
        public bool $excludesSource = false,
        public ?string $sharedAnnounceAbilityId = null,
        public string $oncePerTurnScope = 'controller_ability_name',
        public int $maxUsesPerTurn = 1,
        public bool $reactsAsAttachedWeapon = false,
        public bool $reactsAsControlledBlockedAttacker = false,
        // Flail ("Cuando el portador sea bloqueado"): la fuente es el Arma y el atacante
        // bloqueado es su portador.
        public bool $reactsAsBlockedBearer = false,
    ) {
        if ($id === '' || $sourceZones === [] || $rulesRevision === '') {
            throw new InvalidArgumentException('Trigger definition identity and source zones are required.');
        }
        if (preg_match('/^[a-f0-9]{64}$/', $definitionHash) !== 1) {
            throw new InvalidArgumentException('Trigger definition hash must be SHA-256.');
        }
    }
}
