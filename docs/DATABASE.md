# Base de datos

## Autoridad

MySQL/MariaDB es la fuente permanente. El esquema inicial está dividido en identidad/social, catálogo/mazos, salas/partidas y competición.

## Decisiones

- IDs numéricos para usuarios y registros internos de alta frecuencia.
- ULID para entidades públicas/distribuidas como mazos, salas, partidas y torneos.
- Eventos de partida con secuencia monotónica por partida e idempotencia única.
- `rule_sets` inmutables por versión y checksum de fuente.
- Snapshots de mazo en partidas/torneos para conservar historia aunque el usuario edite el mazo.
- JSON solo para configuración variable, snapshots y payloads; datos consultados frecuentemente tienen columnas e índices.

## Tablas principales

| Área | Tablas |
|---|---|
| Identidad | `users`, `profiles`, `friendships`, `audit_logs` |
| Catálogo y reglas | `external_cards`, `external_sync_runs`, `rule_sets`, `format_rules` |
| Mazos | `decks`, `deck_cards`, `deck_imports`, `deck_validations` |
| Lobby | `rooms`, `room_members` |
| Juego | `matches`, `match_players`, `match_events` |
| Competición | `ranking_seasons`, `ratings`, `rating_changes`, `tournaments`, `tournament_entries` |

## Operación

- Backups con pruebas periódicas de restauración.
- UTC en persistencia; zona horaria solo al presentar.
- Índices y consultas revisados con `EXPLAIN` antes de escalar.
- Retención/archivo de eventos definido por métricas y requisitos de auditoría.
- Resultados y rating se actualizan en una transacción idempotente.

## Identidad en Fase 2

No se agregaron ni modificaron tablas. Se reutilizan `users`, `profiles`, `password_reset_tokens` y `sessions`.

- `users.username`, `email`, hash de contraseña, `status` y marcas temporales son la identidad mínima.
- `users.name` se conserva por compatibilidad y replica el nickname; no almacena nombre legal.
- `profiles.bio` es la única ampliación opcional usada. `avatar_path`, `preferences`, locale y timezone permanecen sin exposición ni escritura desde formularios.
- `sessions.ip_address` y `sessions.user_agent` permanecen en el esquema, pero `database_minimal` no las rellena.
- Los tokens de recuperación expiran a los 60 minutos y su emisión está limitada por configuración y rate limiting de aplicación.

## Importación de mazos en Fase 3

- `external_cards.source_block` limita las coincidencias locales a `IMP` o `FX`; se conservan nombre/edición normalizados, procedencia y fecha de revisión.
- `deck_imports` guarda el hash del token y del archivo, nombre saneado, resumen parseado, propietario, estado y expiración. No guarda el archivo original.
- `decks` registra formato, conteo, estado de importación, reconocimiento y validación.
- `deck_cards.external_card_id` es nullable para no perder líneas válidas aún no reconocidas; el texto original y normalizado queda disponible para resolución posterior.
- Confirmación y archivado son trazables: confirmar una vista previa dos veces devuelve el mismo mazo; archivar usa borrado lógico y conserva `deck_cards`.

## Validación documental en Fase 4

- `rule_sets`: versión, vigencia, documento y checksum por formato; se reutilizó la tabla fundacional.
- `format_rules`: código único dentro de la versión, categoría, fuente/página/sección, parámetros simples, datos requeridos y estados explícitos.
- `deck_validations`: ruleset, hash estructural, versión del validador, estado, resumen, resultados por regla, hash del resultado y vigencia histórica.
- Índices cubren versión única, código de regla, deduplicación y consulta del resultado actual por mazo.
- `decks.rule_set_id`, `validated_at` y `validation_result` mantienen el puntero/resumen actual sin reemplazar el historial.

## Lobby en Fase 5

- Se reutilizan `rooms`, `room_members`, `matches` y `match_players`.
- `rooms.public_id` evita IDs secuenciales; `join_code` es único y `password_hash` nunca conserva texto plano.
- `room_events` registra cambios mínimos sin IP, User-Agent, contraseña ni contenido de mazos.
- La unicidad de `matches.room_id` impide dos partidas desde una sala.

## Tablero asistido en Fase 6

`match_deck_snapshots`, `match_states`, `match_card_instances`, `match_actions` y `match_snapshots` conservan estado autoritativo, historial idempotente y reconstrucción. Mano y orden del Castillo rival nunca se serializan.
## Persistencia de Fase 8

- `matches`: resultado normalizado, motivo, ganador/perdedor, acción final, versión final e integridad.
- `match_players`: último heartbeat, estado derivado y contador mínimo de reconexiones.
- `match_snapshots`: documento v1 con estado e instancias, hash SHA-256 y secuencia asociada.
- `match_actions.private_result_json.reconstruction`: delta interno de reconstrucción; nunca se entrega crudo al cliente.
- `technical_abandonment_requests`: solicitud idempotente, gracia y estado terminal.
- `match_connection_events`: solo hitos relevantes, sin IP ni User-Agent.
- `match_integrity_checks`: resultado sanitario de comprobaciones explícitas.

La migración `2026_08_01_001000` es reversible e idempotente frente a una ejecución DDL parcial. Los datos de partidas se conservan durante desarrollo; el plazo de producción sigue pendiente de definición.
## Persistencia competitiva

Se reutilizan `ranking_seasons`, `ratings` y `rating_changes`. La migración 001100 agrega `season_formats`, cola, exclusión activa y señales de riesgo, además de metadatos ranked en matches y participantes.

La unicidad `season + user + format` separa FX e IMP. `rating_changes` conserva un movimiento por usuario/partida; no se actualiza ni borra como parte del flujo normal. `competitive_risk_flags` registra señales sanitizadas, nunca IP, User-Agent o dispositivo.
# Tablas de efectos (Fase 10)

`card_effect_definitions` identifica la automatización; `card_effect_versions` conserva JSON y hash inmutables; `pending_effects`, `match_effect_locks` y `effect_choices` persisten elecciones; `effect_executions` enlaza versión, acción y transición. Las FK históricas usan restricción y las entidades transitorias dependen de la partida. La migración `001200` fue probada con apply, rollback de un paso y reapply.
