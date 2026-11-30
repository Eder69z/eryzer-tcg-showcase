# Tiempo real con Laravel Reverb

## Responsabilidad

Reverb distribuye presencia y eventos ya autorizados. No valida reglas ni conserva el estado oficial.

En Fase 5 Reverb todavía no se usa. Lobby y sala consultan por HTTP cada 7 segundos y envían un heartbeat aproximado cada 60 segundos.

El tablero de Fase 6 consulta cambios cada cuatro segundos mediante `known_version`. Reverb permanece fuera de ejecución y se reserva para Fase 7.

## Implementación de Fase 7

Echo mantiene una única conexión y se suscribe a canales privados autorizados. Los eventos `LobbyRoomChanged`, `RoomStateChanged` y `MatchStateChanged` usan envelope schema 1 y payload mínimo. `SafeRealtimeDispatcher` registra callbacks after-commit y captura fallos de transporte; nunca modifica el resultado HTTP persistido. Polling sigue disponible como recuperación.

La topología inicial es 1v1: dos jugadores autorizados por partida, información pública compartida y un canal privado separado por jugador.

## Canales previstos

- `private-room.{roomId}`: membresía, ready y comienzo.
- `presence-match.{matchId}`: presencia y reconexión.
- `private-match.{matchId}`: eventos públicos de la partida.
- `private-match.{matchId}.player.{userId}`: información privada destinada a un jugador.

Todos requieren autorización en `routes/channels.php`. Nunca se transmite una mano privada en el canal general.

## Flujo de acción

1. Cliente envía acción HTTP/Livewire con idempotencia y versión esperada.
2. Laravel autoriza y ejecuta el caso de uso.
3. MySQL persiste evento y nueva versión atómicamente.
4. Evento `ShouldDispatchAfterCommit` se publica por Reverb.
5. Clientes aplican el evento o piden snapshot si detectan un salto de versión.

## Producción

Reverb, workers y aplicación web son procesos independientes administrados por supervisor. TLS termina en proxy reverso; orígenes permitidos son explícitos. Redis se incorpora para escalar horizontalmente y nunca reemplaza MySQL como autoridad.
## Reconexión de Fase 8

El cliente mantiene deduplicación LRU y ahora detecta gaps de `sequence`, reconexión y reactivación de pestaña. Ante cualquiera de estos casos reemplaza la vista mediante refresh HTTP autoritativo. El heartbeat HTTP corre cada 45 segundos; no se emite por Reverb ni registra datos del navegador.

Los hitos de abandono técnico se emiten en `match.lifecycle.changed`, con el envelope común, después del commit y sin estado privado. Reverb caído no impide historial, replay, heartbeat, acciones ni resolución técnica.
## Eventos competitivos

`competitive.user.{userId}` es privado y solo autoriza al propio usuario. Queue joined/cancelled, match found y rating updated usan el envelope común y entrega after-commit. No incluyen mazo, email ni candidatos rivales. La cola hace polling HTTP y puede redirigir sin Reverb.
# Eventos de efectos (Fase 10)

`match.effect.changed` viaja por el canal privado existente con envelope mínimo. No contiene choices, targets, selección ni contexto privado. La autoridad sigue en POST y `GET /partidas/{match}/efectos/pendiente` funciona como polling/fallback de sincronización.
