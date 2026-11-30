# Eryzer TCG: muestra del motor

Plataforma web para jugar partidas 1 contra 1 en tiempo real de un juego de cartas coleccionables (formatos Imperio y Furia Extendido), con motor de reglas propio, automatización de cartas y un rival controlado por CPU.

**En producción:** [eryzertcg.org](https://eryzertcg.org)

<!-- Captura o GIF del tablero: guardar en docs/img/tablero.png y descomentar
![Tablero de partida](docs/img/tablero.png)
-->

> *English summary:* real-time 1v1 trading card game platform built with Laravel 12, Livewire, Alpine.js and Laravel Reverb, live in production. This repository is a curated sample of the rules engine: server-authoritative actions with optimistic versioning, an append-only event log, and a declarative JSON effect system (1,400+ card effect definitions in the full project). Solo project.

---

## Sobre este repositorio

Eryzer es un producto en producción, así que aquí publico **una muestra del núcleo**, no el proyecto completo. Están las piezas que mejor muestran cómo está diseñado. La muestra no está pensada para ejecutarse por sí sola.

| Proyecto completo | En esta muestra |
|---|---|
| ~227.000 líneas de PHP | Motor de reglas (`app/Domain/Game`) sin los catálogos de cada carta |
| ~2.000 archivos de test | Tests unitarios del motor (`tests/Unit/Domain/Game`) |
| 1.400+ efectos de cartas en JSON | El esquema y 4 efectos de ejemplo |
| ~180 migraciones | Las tablas de partidas, estado y disparadores |
| Rival por CPU | Modelo de valor, estilos y perfil del bot |

## Qué hace el proyecto

- **Partidas 1 contra 1 en tiempo real**: casual, clasificatoria y Mejor de 3, con reconexión y espectadores de sólo lectura.
- **Motor de reglas autoritativo**: el servidor valida cada acción; el cliente nunca decide un resultado.
- **Efectos de cartas declarativos**: cada carta se describe en JSON y un ejecutor común la interpreta.
- **Ery, rival por CPU**, con heurísticas de juego y estilos.
- **Mazos, torneos, ranking, misiones, sellado, perfiles y cosméticos.**

## Stack

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.2+, Laravel 12 |
| Interfaz | Blade, Livewire 4, Alpine.js, Tailwind CSS 4, Vite 7 |
| Tiempo real | Laravel Reverb (WebSockets), Laravel Echo |
| Datos | MySQL 8 / MariaDB 11 |
| Despliegue | Railway |

## Arquitectura

Monolito modular: el dominio (`app/Domain`) no depende de controladores, Blade, Livewire, Eloquent ni Reverb.

```mermaid
flowchart TD
    UI["Blade / Livewire / Alpine"] --> HTTP["Controllers y componentes<br/>(validan y autorizan)"]
    HTTP --> APP["Servicios / casos de uso"]
    APP --> DOM["app/Domain<br/>reglas, estado, acciones"]
    APP --> DB[("MySQL<br/>match_events append-only")]
    APP --> RT["Reverb<br/>(sólo transporte)"]
    RT --> UI
```

### Decisiones de diseño, y dónde verlas

- **Servidor autoritativo con versión esperada**: cada acción trae la versión del estado que vio el cliente. Si no coincide, se rechaza en vez de aplicarse sobre un estado distinto. → [`app/Services/MatchActionService.php`](app/Services/MatchActionService.php)
- **Registro de eventos de sólo inserción**: las correcciones se expresan como eventos compensatorios, lo que permite reconstruir y repetir cualquier partida. → [`database/migrations/`](database/migrations/), [`CanonicalGameEvent`](app/Domain/Game/Data/CanonicalGameEvent.php)
- **Reglas versionadas por formato**: una partida queda fijada a su versión de reglas. → [`FormatRuleSetRegistry`](app/Domain/Game/Rules/FormatRuleSetRegistry.php), [`RuleSetIdentity`](app/Domain/Game/Data/RuleSetIdentity.php)
- **Efectos declarativos validados**: los JSON de cartas se validan contra un esquema antes de importarse. → [`resources/game-effects/`](resources/game-effects/), [`EffectDefinitionValidator`](app/Domain/Game/Effects/EffectDefinitionValidator.php)
- **Combate y disparadores como piezas pequeñas y testeables**: daño, destrucción, orden de disparadores simultáneos, ventanas de respuesta. → [`app/Domain/Game/Rules/`](app/Domain/Game/Rules/), [`tests/Unit/Domain/Game/`](tests/Unit/Domain/Game/)

Más detalle en [docs/](docs/): [Arquitectura](docs/ARCHITECTURE.md) · [Motor del juego](docs/GAME_ENGINE.md) · [Tiempo real](docs/REALTIME.md) · [Base de datos](docs/DATABASE.md).

## Derechos

El código es mío; no tiene licencia de reutilización. Los nombres y textos de las cartas pertenecen a sus respectivos titulares. Eryzer es un proyecto independiente.

## Autor

Eder: diseño, desarrollo y operación del proyecto completo.
