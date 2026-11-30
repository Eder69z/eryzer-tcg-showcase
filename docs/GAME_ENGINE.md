# Motor del juego

> Las secciones por fase conservan la evolución histórica. No leer «todavía no interpreta cartas» como estado global vigente: existe automatización progresiva. Cobertura en DOC/CARTAS_AUTOMATIZADAS.md; coordinación en DOC/PROYECTO/ROADMAP.md.

## Primera versión: tablero asistido

El motor inicial acepta acciones manuales autorizadas y genera eventos versionados. Todavía no interpreta cartas. `AssistedGameEngine` establece el contrato de concurrencia y trazabilidad sin fingir automatización.

Fase 5 solo crea la partida `pending_setup` con dos participantes y snapshots mínimos. No baraja, roba, crea manos ni acepta acciones de juego.

Fase 6 transforma `pending_setup` en tablero asistido. El servidor baraja con CSPRNG, materializa cada copia, controla versión e idempotencia y permite acciones genéricas; los efectos individuales siguen siendo manuales.

El agregado inicial representa siempre una partida 1v1 con dos asientos. Cualquier futura modalidad distinta requerirá una nueva decisión arquitectónica y no debe introducirse mediante excepciones ad hoc.

## Modelo

- `GameState`: estado inmutable con sección pública y datos privados por jugador.
- `GameAction`: intención del jugador con actor, tipo, payload, versión esperada e idempotencia.
- `ActionIntent`: contrato nuevo y explícito para fuente, modo, targets, choices y costes, sin esconderlos dentro de un payload genérico.
- `GameTransition`: nuevo estado y eventos producidos.
- `GameEngine`: contrato estable para cambiar el motor sin acoplar la UI.

## Evolución

1. Zonas, propietarios/controladores y movimiento asistido.
2. Fases, turnos, prioridad y acciones básicas.
3. Validadores por `rule_set`.
4. Palabras clave y efectos comunes.
5. Automatización incremental de cartas con fixtures de reglas.

Cada regla automatizada debe citar DAR/revisión/página y tener pruebas de caso normal, borde y conflicto. Las excepciones no se agregan como condicionales globales: se modelan como políticas o efectos versionados.

## Costes y prioridad en migración

`CostEngine` conserva por separado coste impreso, coste efectivo, modificadores, mínimo del formato y costes adicionales. Los costes adicionales no se convierten en Oro ni se revierten como si fueran efectos.

Las ventanas nuevas fijan un snapshot de `ResponseWindowPolicy`. El comportamiento histórico de dos pases y resolución LIFO se conserva temporalmente con estado `unverified`; no representa una regla universal. La policy de Guerra de Talismanes solo verifica el umbral de dos pases y deja su orden de resolución a la implementación específica del ruleset.

## Turno, combate y eventos

`TurnStructurePolicy` describe por ruleset el orden de Vigilia y Batalla. Imperio incluye sus ventanas documentadas de comienzo; FX conserva sus ventanas particulares antes y después del daño. Un paso ausente en una fuente no se hereda desde el otro formato.

`CombatDamageCalculator` cubre únicamente la comparación documentada de Fuerza por pareja y el daño combinado al Castillo. Prevenciones, reemplazos, inmunidades y triggers se aplicarán en sus ventanas posteriores, no dentro del cálculo aritmético.

`CanonicalEventType` define eventos semánticos estables. Por ejemplo, `card_destroyed`, `card_banished` y `card_moved_zone` son hechos diferentes aunque terminen modificando una zona física.

La declaración de bloqueadores se valida fuera de la UI con relación uno-a-uno y permite declarar cero bloqueos. `CombatState` conserva un paso independiente para resolver disparos de declaración antes de abrir Guerra de Talismanes.

`TriggerCollector` solo descubre y congela candidatos deterministas. No ejecuta texto de cartas durante un movimiento ni decide el orden de disparos simultáneos; esas responsabilidades pertenecen a conditions, ordering y resolución del ruleset.

Los triggers simultáneos se agrupan primero por jugador activo y luego por inactivo. Cuando un controlador tiene varios, el motor exige su elección de orden en vez de usar accidentalmente el orden de base de datos.

Cada `TriggerInstance` se persiste con identidad determinista, revisión y hash de definición. Su evento público permanece consultable y el contexto privado por jugador se cifra. Las elecciones de orden deben contener exactamente el grupo pendiente y quedan registradas por posición.

`TargetValidator` se reutiliza al declarar y al resolver. Un objetivo que cambió de zona, control, tipo o visibilidad deja de ser válido; la definición del efecto decide posteriormente si resuelve parcialmente o queda sin efecto.

`ConditionEvaluator` recibe hechos ya calculados y exige que todas las conditions sean verdaderas. El ejecutor heredado consume este mismo componente, evitando dos interpretaciones distintas. Las cantidades no objetivo que indiquen “en medida de lo posible” usan `OperationQuantityResolver`.

La declaración de bloqueadores está versionada e idempotente. Guerra de Talismanes mantiene prioridad propia: las respuestas no incrementan sus pases y solo dos cesiones consecutivas llevan a Asignación de Daño.

## Validador de construcción de Fase 4

Este validador no ejecuta partidas ni interpreta efectos. Implementa reglas puras por código:

- FX: Castillo exacto de 50 y máximo de copias por nombre.
- Imperio: Castillo exacto de 50, máximo de copias, mínimo combinado de 17 Aliados/Armas/Tótem y una sola versión por nombre.

Las excepciones individuales solo se aplican si el snapshot factual provee `is_basic_gold` o `deck_copy_limit`. Los datos faltantes producen `unverifiable`. Banlist y ediciones agregan controles de cobertura no verificables y nunca se presumen aprobadas.
## Reconstrucción versionada

Las partidas nuevas del flujo autoritativo conservan `engine_version=motor-v1`. El replay admite snapshots históricos `assisted-1` sin mutarlos y rechaza cualquier versión desconocida. Cada snapshot determinista incluye estado e instancias y cada acción nueva guarda el estado lógico posterior más el delta de cartas. La reconstrucción valida hash, continuidad `previous_version/next_version` y secuencia antes de proyectar una perspectiva.

El replay es lectura: no crea acciones, no altera `match_state` y no emite eventos. Los snapshots heredados sin esquema v1 se consideran `unverifiable`.

## RuleSet fijado por partida

`FormatRuleSet` separa las policies verificadas de Imperio y Furia Extendido. El registro resuelve una pareja exacta de formato y revisión; una revisión no implementada falla de forma cerrada. Las diferencias no confirmadas no reciben valores por semejanza con el otro formato.

Al crear una sala se captura `format_code`, revisión, `corpus_hash`, checksum principal y lista documental. La partida copia ese snapshot. El runtime comprueba que las columnas indexables y el snapshot coincidan, de modo que cambiar posteriormente el ruleset activo no modifica una partida iniciada. Todavía falta fijar en la partida los hashes de cada definición de carta efectivamente utilizada.
## Partidas ranked

Ranked reutiliza `AssistedGameEngine`, snapshots, acciones y reconstrucción. Matchmaking fija temporada, formato y ruleset; el servidor elige el primer jugador. El motor no calcula rating. Tras una finalización trazable, la capa competitiva exige integridad `verified` antes de ejecutar `elo-1`.
# Efectos declarativos (Fase 10)

Opcodes disponibles: robo, movimiento, barajado de castillo, orientación, contador y paso manual. Targets y choices se recalculan en servidor. Mientras existe un pendiente se bloquean acciones ordinarias; resolver o usar fallback genera una acción versionada. Replay usa el delta de `MatchAction` y la versión histórica; integridad verifica hash y correspondencia de versiones.
