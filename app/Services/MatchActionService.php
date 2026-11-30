<?php

namespace App\Services;

use App\Domain\Game\Contracts\GameEngine;
use App\Domain\Game\Data\GameAction;
use App\Domain\Game\Data\GameState;
use App\Domain\Game\GameEngineVersion;
use App\Events\MatchStateChanged;
use App\Models\GameMatch;
use App\Models\MatchAction;
use App\Models\MatchCardInstance;
use App\Models\MatchDeckSnapshot;
use App\Models\MatchPlayer;
use App\Models\MatchState;
use App\Models\PlayerWarning;
use App\Models\User;
use App\Realtime\EventEnvelope;
use App\Realtime\SafeRealtimeDispatcher;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MatchActionService
{
    public const SURRENDER_AFTER_SECONDS = 300;

    public const ENGINE_VERSION = GameEngineVersion::MOTOR_V1;

    public function __construct(
        private readonly GameEngine $engine,
        private readonly SafeRealtimeDispatcher $realtime,
        private readonly MatchStateCodec $codec,
        private readonly ApplyCompetitiveResultService $competitiveResults,
        private readonly BehaviorScoreService $behaviorScore,
        private readonly PlayerWarningService $warnings,
    ) {}

    public function prepare(User $actor, GameMatch $match, int $firstPlayerUserId, string $clientActionId): MatchState
    {
        return DB::transaction(function () use ($actor, $match, $firstPlayerUserId, $clientActionId): MatchState {
            $match = GameMatch::lockForUpdate()->findOrFail($match->id);
            $players = $match->players()->with(['user', 'match'])->lockForUpdate()->get();
            $this->participant($players, $actor);
            if ($existing = MatchState::find($match->id)) {
                return $existing;
            }
            if ($match->status !== 'pending_setup' || $players->count() !== 2 || ! $players->contains('user_id', $firstPlayerUserId)) {
                throw ValidationException::withMessages(['setup' => 'La preparación no es válida.']);
            }
            foreach ($players as $player) {
                $this->snapshotAndInstantiate($match, $player);
            }
            $first = $players->firstWhere('user_id', $firstPlayerUserId);
            $state = [
                'state_version' => 1,
                'turn_number' => 1,
                'active_player_id' => $first->id,
                'priority_player_id' => $first->id,
                'phase_code' => 'agrupacion',
                'setup_status' => 'ready',
                'action_stack' => [],
                'response_window' => null,
                'trigger_queue' => [],
            ];
            $record = MatchState::create([
                'match_id' => $match->id,
                'state_version' => 1,
                'engine_version' => self::ENGINE_VERSION,
                'state_json' => $state,
                'state_hash' => $this->hash($state),
            ]);
            $match->update([
                'status' => 'active',
                'state_version' => 1,
                'started_at' => $match->started_at ?? now(),
            ]);
            $this->action(
                $match,
                $actor,
                $clientActionId,
                'initialize_match',
                [],
                ['message' => 'Partida preparada.'],
                0,
                1,
                ['reconstruction' => app(MatchActionRecorder::class)->reconstruction($match, $state)],
            );
            $this->snapshot($match, $state);

            return $record;
        });
    }

    public function apply(User $actor, GameMatch $match, array $command): MatchState
    {
        return DB::transaction(function () use ($actor, $match, $command): MatchState {
            $match = GameMatch::lockForUpdate()->findOrFail($match->id);
            $player = $this->participant($match->players()->lockForUpdate()->get(), $actor);
            // Idempotencia primero: el reintento de una acción que abrió un efecto devuelve su resultado,
            // no EFFECT_PENDING.
            if (MatchAction::where('match_id', $match->id)
                ->where('client_action_id', $command['client_action_id'])
                ->exists()) {
                return MatchState::findOrFail($match->id);
            }
            if (DB::table('match_effect_locks')->where('match_id', $match->id)->exists()) {
                throw ValidationException::withMessages([
                    'action' => 'EFFECT_PENDING: resuelve o pasa a fallback manual antes de continuar.',
                ]);
            }

            $state = MatchState::lockForUpdate()->findOrFail($match->id);
            $data = $state->state_json;
            if (! hash_equals($state->state_hash, $this->hash($data))) {
                throw ValidationException::withMessages([
                    'action' => 'RECOVERY_REQUIRED: el estado no superó la verificación de integridad.',
                ]);
            }
            if ($match->status !== 'active') {
                throw ValidationException::withMessages(['action' => 'La partida no admite acciones.']);
            }
            if ((int) $command['expected_version'] !== (int) $state->state_version) {
                throw ValidationException::withMessages([
                    'expected_version' => "STALE_STATE: versión actual {$state->state_version}.",
                ]);
            }
            if (data_get($data, 'response_window.status') === 'open' || (array) ($data['action_stack'] ?? []) !== []) {
                throw ValidationException::withMessages([
                    'action' => 'RESPONSE_WINDOW_OPEN: durante una cadena solo puedes responder o pasar prioridad.',
                ]);
            }

            $transition = $this->engine->apply(
                new GameState($match->id, $match->rule_set_id, $state->state_version, $data, []),
                new GameAction(
                    $command['client_action_id'],
                    (int) $command['expected_version'],
                    (string) $actor->id,
                    $command['action_type'],
                    $command['payload'] ?? [],
                ),
            );
            $type = $command['action_type'];
            $payload = $command['payload'] ?? [];
            // Sólo la nota manual (ADR-2510). Mover cartas, girarlas, contadores, robar, barajar y
            // pasar fase o turno "a mano" quedaban abiertos desde el tablero asistido y permitían
            // con un script llevar cartas del Castillo a la mano o enderezar Aliados (RJ,
            // 30-11-2026). Toda jugada pasa por los servicios del motor, que validan las reglas.
            $public = match ($type) {
                'acknowledge_manual_effect' => $this->note($payload),
                default => throw ValidationException::withMessages(['action_type' => 'Acción no permitida.']),
            };

            $previous = $state->state_version;
            $state->state_version = $transition->state->version;
            $data['state_version'] = $state->state_version;
            $state->update([
                'engine_version' => $state->engine_version,
                'state_json' => $data,
                'state_hash' => $this->hash($data),
            ]);
            $match->update(['state_version' => $state->state_version]);
            $this->action(
                $match,
                $actor,
                $command['client_action_id'],
                $type,
                $payload,
                $public,
                $previous,
                $state->state_version,
                ['reconstruction' => app(MatchActionRecorder::class)->reconstruction($match, $data)],
            );
            if ($state->state_version % 10 === 0) {
                $this->snapshot($match, $data, $state->engine_version);
            }

            return $state;
        });
    }

    /**
     * Termina la partida a favor del rival de `$actor`: rendición propia o, con
     * `$reason = 'inactivity'`, por inactividad (ADR-267, MatchInactivityService).
     */
    public function concede(User $actor, GameMatch $match, string $clientActionId, int $expectedVersion, string $reason = 'concession'): void
    {
        $reason = in_array($reason, ['inactivity', 'surrender'], true) ? $reason : 'concession';
        // Rendirse (Eder, 2026-10-18): termina como una derrota normal por Castillo vacío -sin las
        // penalizaciones de abandono, la serie sigue y se ve la pantalla final con su cuenta-. Sólo
        // desde los 5 minutos de partida (antes 10; Eder, 12-11-2026); antes queda "Abandonar".
        $finishReason = $reason === 'surrender' ? MatchEmptyCastleCheck::FINISH_REASON : $reason;
        // En series al mejor de 3 es «Vamos a la Otra» y no espera los 5 minutos (Eder, 09-11-2026).
        $inSeries = $match->room_id !== null && (int) ($match->room?->best_of ?? 1) > 1;
        if ($reason === 'surrender' && $match->mode !== 'tournament' && ! $inSeries && ($match->started_at === null
            || $match->started_at->diffInSeconds(now()) < self::SURRENDER_AFTER_SECONDS)) {
            throw ValidationException::withMessages(['action' => 'Podrás rendirte a partir de los 5 minutos de partida.']);
        }
        $integrityFailure = false;
        DB::transaction(function () use ($actor, $match, $clientActionId, $reason, $finishReason, &$integrityFailure): void {
            $match = GameMatch::lockForUpdate()->findOrFail($match->id);
            $players = $match->players()->lockForUpdate()->get();
            $loser = $this->participant($players, $actor);
            if ($match->status === 'finished') {
                return;
            }
            $state = MatchState::lockForUpdate()->findOrFail($match->id);
            if (! hash_equals($state->state_hash, $this->hash($state->state_json))) {
                // Un estado que no supera la integridad no admite acciones, pero tampoco puede dejar a los
                // jugadores encerrados (RedirectToActiveMatch los devuelve a la partida): salir la cierra sin
                // ganador ni penalización y deja state_json intacto como evidencia.
                $integrityFailure = true;
                $match->update([
                    'status' => 'finished',
                    'finished_at' => now(),
                    'result' => ['reason' => 'integrity_failure'],
                    'result_type' => 'no_result',
                    'finish_reason' => 'integrity_failure',
                    'final_state_version' => $state->state_version,
                    'integrity_status' => 'corrupted',
                ]);

                return;
            }
            // Abandonar es una decisión unilateral e inmediata que no depende de qué más cambió en la partida:
            // un estado distinto al que veía el cliente (reloj, ventana de respuesta, la jugada del rival) no
            // puede impedirle a nadie rendirse (Eder, 2026-10-05: "STALE_STATE" al intentar abandonar). La
            // versión esperada ya no se exige; el resultado se aplica sobre el estado vigente.
            $winner = $players->firstWhere('id', '!=', $loser->id);
            $previous = $state->state_version;
            $data = $state->state_json;
            $data['state_version'] = ++$state->state_version;
            $data['winner_player_id'] = $winner->id;
            $state->update(['state_json' => $data, 'state_hash' => $this->hash($data)]);
            $match->update([
                'status' => 'finished',
                'state_version' => $state->state_version,
                'finished_at' => now(),
                'result' => ['reason' => $finishReason, 'winner_user_id' => $winner->user_id] + ($reason === 'surrender' ? ['surrendered' => true] : []),
                'result_type' => 'win_loss',
                'finish_reason' => $finishReason,
                'winner_user_id' => $winner->user_id,
                'loser_user_id' => $loser->user_id,
                'final_state_version' => $state->state_version,
                'integrity_status' => 'unverifiable',
            ]);
            $action = $this->action(
                $match,
                $actor,
                $clientActionId,
                'concede_match',
                [],
                ['message' => match ($reason) {
                    'inactivity' => $actor->username.' perdió la partida por inactividad.',
                    'surrender' => $actor->username.' se rindió.',
                    default => $actor->username.' concedió la partida.',
                }],
                $previous,
                $state->state_version,
                ['reconstruction' => app(MatchActionRecorder::class)->reconstruction($match, $data)],
            );
            $match->update(['finalized_by_action_id' => $action->id]);
            $winner->update(['winner' => true]);
            $loser->update(['winner' => false]);
            $this->snapshot($match, $data, $state->engine_version);
        });
        if ($integrityFailure) {
            return;
        }
        $resolved = $match->fresh();
        if ($reason === 'inactivity') {
            // Cuenta como desaparecer, en cualquier modo (mismo incidente que el
            // abandono técnico, ADR-078), y suma una advertencia (ADR-263).
            $this->behaviorScore->recordIncident($actor, 'technical_abandonment', null, $resolved, null);
            $this->warnings->issue($actor, PlayerWarning::TYPE_INACTIVITY, $resolved,
                'Estuviste inactivo demasiado tiempo: la partida terminó a favor de tu rival.');
            if ($resolved->mode === 'ranked' && $resolved->room_id === null) {
                $this->competitiveResults->apply($resolved);
            }

            return;
        }
        if ($reason === 'surrender') {
            // Igual que el cierre normal de MatchTurnService: con room_id el LP lo aplica la serie.
            if ($resolved->mode === 'ranked' && $resolved->room_id === null) {
                $this->competitiveResults->apply($resolved);
            }

            return;
        }
        if ($resolved->mode === 'ranked') {
            if ($resolved->room_id === null) {
                // Con room_id, el LP de esta serie ranked lo aplica RoomSeriesService::handleFinishedMatch()
                // una sola vez, sobre el juego decisivo -llamar acá también contaría un juego intermedio.
                $this->competitiveResults->apply($resolved);
            }
            // Cola única (Eder, 12-11-2026): rendirse temprano ya no penaliza la cola, no suma
            // incidente ni advertencia (antes ADR-266).
        }
    }

    private function snapshotAndInstantiate(GameMatch $match, MatchPlayer $player): void
    {
        $deck = $player->deck()->with(['cards.externalCard'])->firstOrFail();
        $cards = $deck->cards->map(fn ($row) => [
            'name' => $row->original_name,
            'edition' => $row->original_edition,
            'quantity' => $row->quantity,
            'external_card_id' => $row->external_card_id,
            'metadata' => $row->externalCard?->snapshot ?? [],
        ])->values()->all();
        MatchDeckSnapshot::create([
            'match_player_id' => $player->id,
            'deck_hash' => $player->deck_hash ?? hash('sha256', json_encode($cards)),
            'validation_id' => $player->deck_validation_id,
            'rules_version' => $match->rules_version,
            'snapshot_json' => ['format' => $match->format_code, 'cards' => $cards],
            'created_at' => now(),
        ]);
        $instances = [];
        foreach ($cards as $index => $card) {
            for ($copy = 0; $copy < $card['quantity']; $copy++) {
                $instances[] = [
                    'index' => $index,
                    'name' => $card['name'],
                    'edition' => $card['edition'],
                    'external_card_id' => $card['external_card_id'] ?? null,
                    'metadata' => $card['metadata'],
                ];
            }
        }
        $this->secureShuffle($match, $instances);
        foreach ($instances as $position => $card) {
            MatchCardInstance::create([
                'match_id' => $match->id,
                'owner_player_id' => $player->id,
                'controller_player_id' => $player->id,
                'snapshot_card_index' => $card['index'],
                'zone_code' => 'castle',
                'position' => $position + 1,
                'face_state' => 'hidden',
                'visibility' => 'private',
                'metadata_json' => [
                    'name' => $card['name'],
                    'edition' => $card['edition'],
                    'external_card_id' => $card['external_card_id'],
                    'card_type' => $card['metadata']['card_type'] ?? null,
                    'metadata_status' => $card['external_card_id'] ? 'verified_reference' : 'unverified',
                ],
            ]);
        }
        app(ChromaCardFinishes::class)->assignToMatch($match, $player);
        // La mano inicial de 8 la roba `MatchPregameFlowService::beginMulligan()` en ambos
        // formatos (DAR IMP 4.2, p. 7); aquí ya no se roba para Imperio (ADR-2158).
    }

    private function note(array $payload): array
    {
        $note = trim(strip_tags((string) ($payload['note'] ?? '')));
        if ($note === '' || mb_strlen($note) > 200) {
            throw ValidationException::withMessages(['note' => 'La nota debe tener entre 1 y 200 caracteres.']);
        }

        return ['message' => 'Efecto manual: '.$note];
    }

    private function participant($players, User $actor): MatchPlayer
    {
        return $players->firstWhere('user_id', $actor->id) ?? throw new AuthorizationException;
    }

    private function secureShuffle(GameMatch $match, array &$items): void
    {
        for ($index = count($items) - 1; $index > 0; $index--) {
            $swap = app(MatchRandom::class)->int($match, 0, $index);
            [$items[$index], $items[$swap]] = [$items[$swap], $items[$index]];
        }
    }

    private function hash(array $state): string
    {
        return hash('sha256', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function action(
        GameMatch $match,
        User $actor,
        string $id,
        string $type,
        array $payload,
        array $public,
        int $previous,
        int $next,
        ?array $private = null,
    ): MatchAction {
        $action = MatchAction::create([
            'match_id' => $match->id,
            'sequence' => MatchAction::where('match_id', $match->id)->max('sequence') + 1,
            'client_action_id' => $id,
            'actor_user_id' => $actor->id,
            'action_type' => $type,
            'payload_json' => $payload,
            'public_result_json' => $public,
            'private_result_json' => $private,
            'previous_version' => $previous,
            'next_version' => $next,
            'status' => 'applied',
            'created_at' => now(),
        ]);
        $this->realtime->dispatch(new MatchStateChanged(new EventEnvelope(
            'match.action.accepted',
            'match',
            $match->public_id,
            (int) $action->sequence,
            $next,
            ['action_type' => $type],
        )));

        return $action;
    }

    private function snapshot(
        GameMatch $match,
        array $state,
        string $engineVersion = self::ENGINE_VERSION,
    ): void {
        $document = $this->codec->document($state, $this->codec->cards($match));
        app(MatchActionRecorder::class)->storeSnapshot($match, (int) $state['state_version'], (int) MatchAction::where('match_id', $match->id)->max('sequence'), $engineVersion, $document);
    }
}
