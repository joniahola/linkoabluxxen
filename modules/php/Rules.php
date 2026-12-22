<?php
/**
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * LinkoAbluxxen implementation : © Joni Ahola aholanjoni@gmail.com
 */
declare(strict_types=1);

namespace Bga\Games\linko;

/**
 * Pure rule logic with no dependency on the BGA framework, so it can be unit tested
 * locally (see tests/). Cards are Deck component arrays: at least 'id' and 'type',
 * plus 'location_arg' for pool cards. Values may be strings, as they come from the DB.
 */
final class Rules
{
    public const JOKER = 14;
    /** Effective value of jokers played without number cards: higher than 13. */
    public const LONE_JOKER_VALUE = 15;

    public const VARIANT_BASE     = 1;
    public const VARIANT_ADVANCED = 2;
    public const VARIANT_EXPERT   = 3;

    public const POOL_SIZE   = 6;
    public const SHADOW_SIZE = 13;

    public static function isJoker(array $card): bool
    {
        return intval($card['type']) === self::JOKER;
    }

    /** Value of a set of cards: its number card's value, or 15 if it has only jokers. */
    public static function effectiveValue(array $cards): int
    {
        foreach ($cards as $card) {
            if (!self::isJoker($card)) {
                return intval($card['type']);
            }
        }
        return self::LONE_JOKER_VALUE;
    }

    /** A play is one or more cards of the same number; jokers are wild. */
    public static function isValidPlay(array $cards): bool
    {
        if (empty($cards)) {
            return false;
        }
        $numbers = array_unique(array_map(
            fn($c) => intval($c['type']),
            array_filter($cards, fn($c) => !self::isJoker($c))
        ));
        return count($numbers) <= 1;
    }

    /**
     * True when the played cards abluxx a player's top layer: the same number of cards
     * and a higher value. Lone jokers can't be beaten, except in the expert variant,
     * where 1s abluxx both 13s and lone jokers.
     */
    public static function canAbluxx(array $playedCards, array $topLayer, int $variant): bool
    {
        if (empty($playedCards) || count($playedCards) !== count($topLayer)) {
            return false;
        }
        $playedValue = self::effectiveValue($playedCards);
        $layerValue  = self::effectiveValue($topLayer);

        if ($playedValue > $layerValue) {
            return true;
        }
        return $variant === self::VARIANT_EXPERT && $playedValue === 1 && $layerValue >= 13;
    }

    /**
     * The Duel: sets of Shadow Display cards the played cards can abluxx, lowest value
     * first. A set is all the cards of one value, and it must have exactly as many cards
     * as were played (open rule question, see misc/rules.md).
     *
     * @return array<int, array{value: int, card_ids: int[]}>
     */
    public static function shadowluxxOptions(array $shadowCards, array $playedCards): array
    {
        if (empty($playedCards)) {
            return [];
        }
        $playedCount = count($playedCards);
        $playedValue = self::effectiveValue($playedCards);

        $byValue = [];
        foreach ($shadowCards as $card) {
            $byValue[intval($card['type'])][] = intval($card['id']);
        }
        ksort($byValue);

        $options = [];
        foreach ($byValue as $value => $cardIds) {
            if (count($cardIds) === $playedCount && $playedValue > $value) {
                sort($cardIds);
                $options[] = ['value' => $value, 'card_ids' => $cardIds];
            }
        }
        return $options;
    }

    /** True when a card revealed for the Shadow Display goes to the pool instead. */
    public static function goesToPoolFromShadow(array $card): bool
    {
        return intval($card['type']) >= 13;
    }

    /**
     * Pool group ID of a card: its own ID for a single card (location_arg 0), otherwise
     * the group's base card ID stored in location_arg.
     */
    public static function poolGroupId(array $card): int
    {
        $groupId = intval($card['location_arg'] ?? 0);
        return $groupId === 0 ? intval($card['id']) : $groupId;
    }

    /** The cards drawn together with $card: its whole group, or just the card. */
    public static function poolGroup(array $pool, array $card): array
    {
        $groupId = self::poolGroupId($card);
        return array_values(array_filter($pool, fn($c) => self::poolGroupId($c) === $groupId));
    }

    /** @return array<int, int> pool card ID => group ID */
    public static function poolGroupMap(array $pool): array
    {
        $map = [];
        foreach ($pool as $card) {
            $map[intval($card['id'])] = self::poolGroupId($card);
        }
        return $map;
    }

    /**
     * The single pool card a 13 or joker from the Shadow Display is placed on: the lowest
     * value, lowest ID on ties. Null when the pool has no single card.
     */
    public static function lowestSingleCardId(array $pool): ?int
    {
        $best = null;
        foreach ($pool as $card) {
            if (intval($card['location_arg'] ?? 0) !== 0) {
                continue;
            }
            $value = self::effectiveValue([$card]);
            $id    = intval($card['id']);
            if ($best === null || $value < $best['value'] || ($value === $best['value'] && $id < $best['id'])) {
                $best = ['id' => $id, 'value' => $value];
            }
        }
        return $best['id'] ?? null;
    }

    /** Cards to add to the pool to refill it to six cards (group cards count one by one). */
    public static function poolRefillCount(int $poolCount, int $deckCount): int
    {
        return max(0, min(self::POOL_SIZE - $poolCount, $deckCount));
    }

    /**
     * Base game only: a player who couldn't abluxx from anyone (the Shadow Display
     * included) may draw one card, if there is anything to draw.
     */
    public static function mayDrawAfterFailedAbluxx(int $variant, bool $abluxxed, bool $canDraw): bool
    {
        return $variant === self::VARIANT_BASE && !$abluxxed && $canDraw;
    }

    /**
     * The game ends when a player has no hand cards left, or when the deck has run out
     * and the last pool card has been taken.
     *
     * @param int[] $handCounts
     */
    public static function isGameOver(array $handCounts, int $poolCount, int $deckCount): bool
    {
        if (in_array(0, array_map('intval', $handCounts), true)) {
            return true;
        }
        return $poolCount === 0 && $deckCount === 0;
    }

    /**
     * Final score (+1 per card in the display, −1 per card in hand) and tie breaker
     * (fewer hand cards is better, so it's the negated hand count).
     *
     * @return array{score: int, tie_breaker: int}
     */
    public static function finalScore(int $displayCards, int $handCards): array
    {
        return ['score' => $displayCards - $handCards, 'tie_breaker' => -$handCards];
    }

    /**
     * Player IDs in turn order, starting after $startPlayerId.
     *
     * @param int[] $playerIdsInOrder
     * @return int[]
     */
    public static function clockwiseFrom(array $playerIdsInOrder, int $startPlayerId): array
    {
        $ids      = array_map('intval', array_values($playerIdsInOrder));
        $startIdx = array_search($startPlayerId, $ids, true);
        if ($startIdx === false) {
            return [];
        }
        return array_merge(array_slice($ids, $startIdx + 1), array_slice($ids, 0, $startIdx));
    }
}
