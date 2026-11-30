<?php

namespace App\Domain\Ery;

/**
 * Perillas de la heurística de Ery (ver DOC/ERY/ERY_HEURISTICA.md).
 *
 * `current()` es la versión ajustada con laboratorio; `original()` la primera,
 * más conservadora (guarda Oro para responder y sólo ataca con quien ningún
 * defensor vence). Ery juega con `current()`; `original()` queda para medir.
 */
final class EryProfile
{
    public function __construct(
        public readonly int $maxHeldGold,
        public readonly float $responseMargin,
        public readonly bool $smartAttack,
        public readonly float $attackLossWeight = 2.0,
        public readonly int $lowCastleKeepDefender = 18,
        public readonly int $safeCastleWhenBlocking = 8,
        public readonly int $warThreat = 3,
        public readonly float $uniqueSurcharge = 2.0,
        public readonly bool $usesIntent = true,
        public readonly bool $readsHand = true,
        public readonly bool $baits = true,
        public readonly bool $drawGo = true,
        // Eder, 09-11-2026 ("se gasta todo y le termino anulando todo yo"):
        // no gastar su única respuesta (Necromancia) sólo para Robar mientras el rival tenga qué jugar,
        public readonly bool $holdsAnswers = true,
        // no bajar más Aliados yendo ganando la mesa con la mano corta y el rival con Oro para anular,
        public readonly bool $paces = true,
        // y preferir las cartas que Roban o recuperan cartas una y otra vez (robo constante, recursión).
        public readonly bool $valuesEngines = true,
        // Mercaderes en la Reserva cuenta como un bloqueador para el turno rival al decidir cuántos atacan.
        public readonly bool $trustsStandIns = true,
        // Carrera (11-11-2026, 0 de 30 contra personas): no deja la Línea de Defensa vacía si el
        // contraataque rival, con lo que Bota al atacar o por turno, la mata o le gana la carrera.
        public readonly bool $racesWithRiders = true,
        // Al bloquear cuenta con el bono que el rival puede darle al atacante en la Guerra de
        // Talismanes (11-11-2026: atacan con Fuerza 1 y la potencian contra el bloqueador).
        public readonly bool $fearsPumps = true,
        // Bloquea al atacante que al hacer daño Destruye (Akusha) con el Aliado que iba a morir
        // igual, si lo frena del todo: sin daño no hay Destruir ni Robo (Eder, 12-11-2026).
        public readonly bool $blocksDamageRemoval = true,
        // Mulligan: una mano de 1 Oro sin ninguna carta barata que Robe se devuelve (11-11-2026).
        public readonly bool $oneGoldNeedsDraw = true,
        // Guarda el Oro de su respuesta más barata cuando el próximo ataque rival la pone en peligro.
        public readonly bool $holdsWhenInDanger = true,
        // Perillas de la tanda del 11-11-2026 para medirlas en el laboratorio (A/B por asiento):
        // quitar la amenaza que pesa antes de bajar cartas y romper el Oro retenido (ADR-1338, 1340, 1344),
        public readonly bool $removesFirst = true,
        // desarrollar aunque la mano sea de respuestas si va por debajo en Aliados (ADR-1342),
        public readonly bool $developsWhenBehind = true,
        // y "bajo Oro y finalizo" sólo con la mesa rival quieta (ADR-1336).
        public readonly bool $strictDrawGo = true,
        // Ataque elegido imaginando cada plan con el modelo de valor (ADR-1170). Sólo decide si
        // el modelo publicado está activo (`ery_cycle.py` lo activa si le gana a la Ery actual).
        public readonly bool $usesValueModel = true,
        // Otro modelo que el publicado (ruta), para que el laboratorio pruebe un candidato.
        public readonly ?string $valueModel = null,
        // Con una sola respuesta en la mano y Oro de sobra, guarda lo que cuesta en vez de gastarlo
        // todo en su turno (15-11-2026: las personas que ganan responden 0,39 jugadas rivales por
        // cada una; Ery 0,16, y perdía con Necromancia en la mano y 0 Oro ante el combo rival).
        public readonly bool $keepsOneAnswer = true,
        // Ataca contando las subidas de Fuerza propias que le quedan para la Guerra de Talismanes
        // (Kennyo, En no Ozuna, An Torc, Kirin) y las usa después del bloqueo, encima de la subida
        // rival, en vez de gastarlas en la Vigilia (idea de Eder, 15-11-2026).
        public readonly bool $trustsOwnPumps = true,
        // Convierte Mercaderes en su propio turno para atacar si suma daño sin perder Aliados
        // (patrones de 824 partidas, 15-11-2026).
        public readonly bool $attacksWithStandIns = true,
        // Revisión del 28-11-2026 (3.051 partidas): las personas hacen Mulligan el 26 % de las veces
        // y Ery el 6 %; un 22 % de las manos trae 1 Oro o menos. Una mano de 1 Oro sólo se conserva
        // si es excepcional (`ONE_GOLD_STRICT_SCORE`).
        public readonly bool $mulligansOneGold = true,
        // Talismanes de modos que también responden (Necromancia, Morir de Pie): en el turno propio
        // sólo si lo que quitan vale más que guardarlos para responder (las personas los usan en su
        // turno el 7 % y el 25 % de las veces; Ery, el 33 % y el 69 %).
        public readonly bool $holdsModalAnswers = true,
        // "Saber quedarse" (Eder, 28-11-2026): sin una jugada que valga la pena, con una respuesta en
        // la mano y Oro para pagarla, termina el turno guardándolo aunque no le sobren dos Oros.
        public readonly bool $waitsWithAnswers = true,
        // Economía de cartas: con la mano corta en los turnos medios, lo que Roba pesa más al elegir.
        public readonly bool $refillsHand = true,
        // Amenaza de lo que juega el rival corregida por cuánto contestan las personas esa carta.
        public readonly bool $learnsAnswers = true,
        // Plan del mazo (`"plan"` de la lista en resources/ery/decks): con uno de control juega como
        // las personas que ganan con esos mazos (revisión del 28-11-2026: responden 0,48 jugadas rivales
        // por cada una, Ery 0,24; atacan en su primer turno el 15 %, Ery el 31 %).
        public readonly bool $playsDeckPlan = true,
        // Oro que debe sobrar, además del de la respuesta guardada, para guardarla (`oneAnswerHold`).
        public readonly int $answerSpareGold = EryHeuristic::ONE_ANSWER_SPARE_GOLD,
        // "Saber quedarse" también con la mesa pareja en Aliados (no sólo yendo adelante).
        public readonly bool $waitsOnEvenBoard = false,
        // ...y en sus dos primeros turnos aunque no tenga Aliados en juego.
        public readonly bool $waitsEarly = false,
        // Cartas calibradas con el estado por turno de 2.717 partidas (28-11-2026): Ojo Asesino desde dos
        // cartas en la mano rival, Traición con menos que quitar, Robar tres por encima del Oro guardado.
        public readonly bool $playsLikeWinners = true,
        // Combo de Robo por la Fuerza del portador (Kusanagi, buscada por Katana): subir antes la Fuerza
        // del portador y usar el Oro para Armas (Forja de Enanos). Eder, 28-11-2026, mazo Bestia.
        public readonly bool $drawCombo = true,
    ) {}

    public static function current(): self
    {
        return new self(maxHeldGold: 0, responseMargin: 0.0, smartAttack: true);
    }

    public static function original(): self
    {
        return new self(maxHeldGold: 2, responseMargin: 1.5, smartAttack: false, usesIntent: false);
    }
}
