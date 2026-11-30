# Arquitectura

## Forma del sistema

Eryzer comienza como monolito modular Laravel. Es la opción más segura para un equipo pequeño: una transacción, un despliegue y límites internos claros. Los módulos pueden extraerse posteriormente porque el dominio no depende de la interfaz ni del transporte.

El producto vigente es una aplicación web de partidas 1v1 en tiempo real, exclusivamente de Furia Extendido. Imperio conserva compatibilidad histórica para partidas y series existentes. Una partida tiene exactamente dos asientos de jugador; los espectadores son de solo lectura, sin decisiones ni información privada (ADR-114). Equipos y mesas multijugador quedan fuera de alcance.

El mapa de rutas actuales está en DOC/PROYECTO/INDICE_PROYECTO.md. Las secciones por fase describen su evolución, no certifican flags ni despliegues actuales.

```text
Blade / Livewire / HTTP
          |
      Application
   casos de uso y políticas
          |
        Domain
 acciones, estado, reglas, contratos
       /      \
Infrastructure  Persistence
Local/Reverb     MySQL/MariaDB
```

## Módulos

- Identity: usuarios, perfiles y autenticación.
- Social: amistades, presencia y bloqueos futuros.
- Catalog: cartas propias de Eryzer, procedencia y snapshots.
- Decks: construcción, importación y validación versionada.
- Lobby: salas, miembros y preparación.
- Game: acciones, estado, eventos y reglas por formato.
- Competitive: temporadas, rating y torneos.
- Governance: administración y auditoría.

## Consistencia de partidas

Cada acción contiene `expectedVersion` e `idempotencyKey`. El servidor bloquea/carga el agregado, verifica versión, aplica el motor, persiste el evento y actualiza `state_version` dentro de una transacción. Solo después del commit se emite por Reverb. Un cliente desactualizado debe resincronizarse.

## Escalado

## Lobby HTTP provisional

`RoomService` centraliza creación, ingreso, preparación, salida, autoridad e inicio bajo transacciones y locks. `RoomDeckEligibilityPolicy` permite estados documentales provisionales en casual sin presentarlos como legalidad. El polling solo consulta estado y el heartbeat separado no renueva expiración.

## Transporte Reverb

Reverb notifica cambios confirmados, pero no recibe acciones autoritativas. Los canales verifican membresía y los clientes recuperan su vista permitida mediante HTTP. El transporte puede fallar sin alterar la transacción de sala o partida.

## Escalado

1. Un proceso web, workers de cola y un proceso Reverb en desarrollo.
2. Procesos web/worker/Reverb separados en producción.
3. Redis para colas, cache, coordinación y escalado horizontal de Reverb.
4. Réplicas de lectura y partición/archivo de `match_events` solo cuando métricas reales lo exijan.

No se introducen microservicios antes de contar con límites de carga o equipos independientes que los justifiquen.

## Identidad y sesión

Los controladores de autenticación validan mediante Form Requests y usan los servicios oficiales de Auth, Password Broker y verificación firmada de Laravel. El perfil siempre se resuelve desde el usuario autenticado; no recibe un ID editable.

Las sesiones usan `database_minimal`: una extensión del manejador de base de datos que conserva `user_id`, payload cifrado y actividad necesaria para expiración/revocación, pero no recopila IP ni User-Agent. Cambiar o restablecer la contraseña revoca las demás sesiones conocidas.

La verificación de correo está preparada pero no es requisito para `/inicio` en esta fase. Las futuras rutas que la exijan deberán declarar middleware `verified` de forma explícita.

## Catálogo e importación manual

`CardCatalog` es un puerto del dominio. Su adaptador actual consulta únicamente `external_cards`, cachea resoluciones y aplica una correspondencia cerrada: `Imperio -> IMP` y `Furia Extendido -> FX`. No realiza HTTP.

Los parsers TXT/CSV son servicios de dominio sin Eloquent. La aplicación analiza el archivo temporal, normaliza y resuelve referencias, persiste una vista previa privada con token almacenado como hash y descarta el original. La confirmación usa transacción y bloqueo de fila; es idempotente y consolida duplicados. Las cartas no resueltas se conservan como texto original para revisión humana.

## Reglas documentales

`rule_sets` es la raíz inmutable/versionada por formato. `format_rules` conserva fichas, parámetros simples y referencias al DAR; nunca ejecuta lógica almacenada. Los validadores en `app/Domain/Decks/Validation` reciben datos puros y devuelven resultados sin Eloquent, HTTP o Blade.

`DeckValidationService` traduce el snapshot persistido a entradas del dominio, elige en servidor el ruleset activo y vigente, calcula un hash estructural y persiste `deck_validations` en una transacción. La combinación mazo/ruleset/hash/versión de validador deduplica cálculos idénticos. El historial no se reescribe; `is_current` y la comparación de hashes/versiones exponen obsolescencia.
## Fase 8: reconstrucción e historial

`MatchReconstructionService` lee el snapshot válido más cercano, verifica hash, motor, secuencia y versiones, y aplica deltas deterministas sin persistir. `ReplayService` reutiliza esa reconstrucción y `ReplayStatePresenter` redacta zonas por participante y secuencia. `MatchIntegrityService` puede persistir diagnósticos explícitos; el comando de diagnóstico usa modo de solo lectura.

`TechnicalAbandonmentService` serializa heartbeat, solicitud, cancelación y resolución con locks. Los tiempos provienen del servidor. Reverb solo anuncia cambios after-commit; historial, replay, acciones y heartbeat funcionan por HTTP/MySQL.
## Fase 9: límite competitivo

`CompetitiveFeature` bloquea capacidades en servidor. `RankedDeckEligibilityPolicy` es más estricta que la política casual y conserva el bloqueo `competitive_not_ready`. `CompetitiveQueueService` controla una única entrada activa mediante tabla de exclusión; `CompetitiveMatchmakingService` revalida y crea partidas `ranked` usando el motor existente.

`RatingCalculator` es dominio puro. `ApplyCompetitiveResultService` verifica resultado, integridad y snapshots bajo transacción, escribe ledger y luego actualiza perfiles. Reverb notifica al canal privado del usuario; polling continúa como fallback.
# Automatización progresiva de efectos (Fase 10)

La automatización declarativa extiende el motor `assisted-1`: registro y versiones seleccionan datos; un executor de opcodes cerrado ejecuta dentro de la misma transacción y registra las mismas acciones/snapshots. Un lock por partida representa elecciones pendientes. Reverb solo notifica y el flujo HTTP autoritativo conserva `expected_version` e idempotencia. Todos los flags parten apagados y el tablero manual siempre permanece disponible.
