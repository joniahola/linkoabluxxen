<?php
declare(strict_types=1);

namespace Bga\Games\linko\Tests;

use Bga\Games\linko\Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    private const X = Rules::JOKER;

    /** A Deck component card array, with string values like the DB returns. */
    private static function card(int $id, int $type, int $locationArg = 0): array
    {
        return ['id' => (string)$id, 'type' => (string)$type, 'location_arg' => (string)$locationArg];
    }

    /** Cards of the given types with IDs starting at $firstId. */
    private static function cards(array $types, int $firstId = 1): array
    {
        $cards = [];
        foreach (array_values($types) as $i => $type) {
            $cards[] = self::card($firstId + $i, $type);
        }
        return $cards;
    }

    // -------------------------------------------------------------------------
    // Card values and valid plays
    // -------------------------------------------------------------------------

    public static function effectiveValueProvider(): array
    {
        return [
            'single number'          => [[7], 7],
            'several of a number'    => [[4, 4, 4], 4],
            'number with joker'      => [[4, self::X, 4], 4],
            'joker first'            => [[self::X, 9], 9],
            'lone joker'             => [[self::X], 15],
            'several lone jokers'    => [[self::X, self::X], 15],
        ];
    }

    #[DataProvider('effectiveValueProvider')]
    public function testEffectiveValue(array $types, int $expected): void
    {
        $this->assertSame($expected, Rules::effectiveValue(self::cards($types)));
    }

    public static function validPlayProvider(): array
    {
        return [
            'one card'                => [[5], true],
            'same numbers'            => [[5, 5, 5], true],
            'numbers with jokers'     => [[5, self::X, 5, self::X], true],
            'only jokers'             => [[self::X, self::X], true],
            'different numbers'       => [[5, 6], false],
            'different with a joker'  => [[5, self::X, 6], false],
            'nothing'                 => [[], false],
        ];
    }

    #[DataProvider('validPlayProvider')]
    public function testIsValidPlay(array $types, bool $expected): void
    {
        $this->assertSame($expected, Rules::isValidPlay(self::cards($types)));
    }

    // -------------------------------------------------------------------------
    // Abluxxing another player's top layer
    // -------------------------------------------------------------------------

    public static function abluxxProvider(): array
    {
        $base     = Rules::VARIANT_BASE;
        $advanced = Rules::VARIANT_ADVANCED;
        $expert   = Rules::VARIANT_EXPERT;
        $x        = self::X;

        return [
            // Rules example: Niko's three 7s abluxx Louis' three 3s...
            'same count, higher value'          => [[7, 7, 7], [3, 3, 3], $base, true],
            // ...but not Caro's 2 cards
            'different count'                   => [[7, 7, 7], [5, 5], $base, false],
            // Caro's 13 doesn't abluxx Louis' 13
            'equal value'                       => [[13], [13], $base, false],
            'lower value'                       => [[3], [8], $base, false],
            'joker takes the number value'      => [[4, 4, 4, $x], [3, 3, 3, 3], $base, true],
            'jokers in the layer count too'     => [[9, 9], [8, $x], $base, true],
            'lone jokers beat 13s'              => [[$x, $x], [13, 13], $base, true],
            'lone jokers can\'t be abluxxed'    => [[$x], [$x], $base, false],
            'nothing beats lone jokers'         => [[13], [$x], $base, false],
            'empty play'                        => [[], [], $base, false],

            // Expert variant: 1s abluxx 13s and lone jokers
            '1s beat 13s in expert'             => [[1, 1], [13, 13], $expert, true],
            '1s beat lone jokers in expert'     => [[1], [$x], $expert, true],
            '1 + joker counts as 1s in expert'  => [[1, $x], [13, $x], $expert, true],
            '1s don\'t beat 12s in expert'      => [[1], [12], $expert, false],
            'higher still beats 1s in expert'   => [[2], [1], $expert, true],
            'count still matters in expert'     => [[1], [13, 13], $expert, false],
            '1s don\'t beat 13s in base'        => [[1], [13], $base, false],
            '1s don\'t beat 13s in advanced'    => [[1], [13], $advanced, false],
            '1s don\'t beat lone jokers (base)' => [[1], [$x], $base, false],
        ];
    }

    #[DataProvider('abluxxProvider')]
    public function testCanAbluxx(array $played, array $layer, int $variant, bool $expected): void
    {
        $this->assertSame(
            $expected,
            Rules::canAbluxx(self::cards($played, 1), self::cards($layer, 50), $variant)
        );
    }

    // -------------------------------------------------------------------------
    // The Duel: Shadow Display
    // -------------------------------------------------------------------------

    public function testShadowluxxTakesTheSetWithTheSameNumberOfCards(): void
    {
        $shadow = [self::card(10, 3), self::card(11, 3), self::card(12, 8), self::card(13, 5)];

        $options = Rules::shadowluxxOptions($shadow, self::cards([7, 7]));

        $this->assertSame([['value' => 3, 'card_ids' => [10, 11]]], $options);
    }

    public function testShadowluxxNeedsAnExactCountMatch(): void
    {
        // Open rule question: three 5s in the Shadow Display, two 7s played
        $shadow = [self::card(10, 5), self::card(11, 5), self::card(12, 5)];

        $this->assertSame([], Rules::shadowluxxOptions($shadow, self::cards([7, 7])));
    }

    public function testShadowluxxListsAllOptionsLowestFirst(): void
    {
        $shadow = [self::card(10, 6), self::card(11, 2), self::card(12, 9), self::card(13, 4)];

        $options = Rules::shadowluxxOptions($shadow, self::cards([7]));

        $this->assertSame([2, 4, 6], array_column($options, 'value'));
    }

    public function testShadowluxxNeedsAHigherValue(): void
    {
        $shadow = [self::card(10, 7), self::card(11, 9)];

        $this->assertSame([], Rules::shadowluxxOptions($shadow, self::cards([7])));
    }

    public function testLoneJokersShadowluxxAnyValueWithTheSameCount(): void
    {
        $shadow = [self::card(10, 12), self::card(11, 12), self::card(12, 1)];

        $options = Rules::shadowluxxOptions($shadow, self::cards([self::X, self::X]));

        $this->assertSame([['value' => 12, 'card_ids' => [10, 11]]], $options);
    }

    public function testShadowluxxWithNothingToCompare(): void
    {
        $this->assertSame([], Rules::shadowluxxOptions([], self::cards([7])));
        $this->assertSame([], Rules::shadowluxxOptions([self::card(10, 2)], []));
    }

    public function testOnly13sAndJokersGoToThePoolFromTheShadowDisplay(): void
    {
        $this->assertFalse(Rules::goesToPoolFromShadow(self::card(1, 12)));
        $this->assertTrue(Rules::goesToPoolFromShadow(self::card(2, 13)));
        $this->assertTrue(Rules::goesToPoolFromShadow(self::card(3, self::X)));
    }

    // -------------------------------------------------------------------------
    // The Duel: pool groups
    // -------------------------------------------------------------------------

    /** Pool with a group (base 20: a 2 with a 13 and a joker on top) and two single cards. */
    private static function poolWithGroup(): array
    {
        return [
            self::card(20, 2, 20),
            self::card(21, 13, 20),
            self::card(22, self::X, 20),
            self::card(30, 9),
            self::card(31, 5),
        ];
    }

    public function testDrawingASingleCardTakesOnlyThatCard(): void
    {
        $group = Rules::poolGroup(self::poolWithGroup(), self::card(30, 9));

        $this->assertSame([30], array_map('intval', array_column($group, 'id')));
    }

    public function testDrawingAnyCardOfAGroupTakesTheWholeGroup(): void
    {
        $pool = self::poolWithGroup();

        foreach ([0, 1, 2] as $i) {
            $group = Rules::poolGroup($pool, $pool[$i]);
            $this->assertSame([20, 21, 22], array_map('intval', array_column($group, 'id')));
        }
    }

    public function testPoolGroupMap(): void
    {
        $this->assertSame(
            [20 => 20, 21 => 20, 22 => 20, 30 => 30, 31 => 31],
            Rules::poolGroupMap(self::poolWithGroup())
        );
    }

    public function testShadowCardsGoOnTheLowestSingleCard(): void
    {
        // The 2 is lowest but already a group, so the single 5 is chosen
        $this->assertSame(31, Rules::lowestSingleCardId(self::poolWithGroup()));
    }

    public function testLowestSingleCardTieGoesToTheLowestId(): void
    {
        $pool = [self::card(40, 4), self::card(35, 4), self::card(36, 8)];

        $this->assertSame(35, Rules::lowestSingleCardId($pool));
    }

    public function testASingleJokerInThePoolCountsAsTheHighestCard(): void
    {
        $pool = [self::card(40, self::X), self::card(41, 13)];

        $this->assertSame(41, Rules::lowestSingleCardId($pool));
    }

    public function testNoSingleCardInThePool(): void
    {
        // Open rule question: the card is then added to the pool on its own
        $this->assertNull(Rules::lowestSingleCardId([self::card(20, 2, 20), self::card(21, 13, 20)]));
        $this->assertNull(Rules::lowestSingleCardId([]));
    }

    public static function poolRefillProvider(): array
    {
        return [
            'refill missing cards'           => [3, 10, 3],
            'deck runs short'                => [3, 1, 1],
            'pool full'                      => [6, 10, 0],
            'group cards count one by one'   => [8, 10, 0],
            'deck empty'                     => [2, 0, 0],
        ];
    }

    #[DataProvider('poolRefillProvider')]
    public function testPoolRefillCount(int $poolCount, int $deckCount, int $expected): void
    {
        $this->assertSame($expected, Rules::poolRefillCount($poolCount, $deckCount));
    }

    // -------------------------------------------------------------------------
    // Turn flow, game end and scoring
    // -------------------------------------------------------------------------

    public static function drawAfterFailedAbluxxProvider(): array
    {
        return [
            'base game'                      => [Rules::VARIANT_BASE, false, true, true],
            'base, abluxxed (or shadowluxx)' => [Rules::VARIANT_BASE, true, true, false],
            'base, nothing left to draw'     => [Rules::VARIANT_BASE, false, false, false],
            'advanced'                       => [Rules::VARIANT_ADVANCED, false, true, false],
            'expert'                         => [Rules::VARIANT_EXPERT, false, true, false],
        ];
    }

    #[DataProvider('drawAfterFailedAbluxxProvider')]
    public function testMayDrawAfterFailedAbluxx(int $variant, bool $abluxxed, bool $canDraw, bool $expected): void
    {
        $this->assertSame($expected, Rules::mayDrawAfterFailedAbluxx($variant, $abluxxed, $canDraw));
    }

    public static function gameOverProvider(): array
    {
        return [
            'game goes on'                   => [[5, 3, 8], 6, 20, false],
            'a player has no cards left'     => [[5, 0, 8], 6, 20, true],
            'hand counts as strings'         => [['5', '0'], 6, 20, true],
            'deck empty, pool still has some'=> [[5, 3], 2, 0, false],
            'deck and pool empty'            => [[5, 3], 0, 0, true],
            'pool empty, deck not'           => [[5, 3], 0, 4, false],
        ];
    }

    #[DataProvider('gameOverProvider')]
    public function testIsGameOver(array $handCounts, int $poolCount, int $deckCount, bool $expected): void
    {
        $this->assertSame($expected, Rules::isGameOver($handCounts, $poolCount, $deckCount));
    }

    public function testFinalScoreAndTieBreaker(): void
    {
        $this->assertSame(['score' => 7, 'tie_breaker' => -3], Rules::finalScore(10, 3));
        $this->assertSame(['score' => -4, 'tie_breaker' => -4], Rules::finalScore(0, 4));
    }

    public function testFewerHandCardsWinsTheTieBreaker(): void
    {
        $a = Rules::finalScore(8, 2);
        $b = Rules::finalScore(9, 3);

        $this->assertSame($a['score'], $b['score']);
        $this->assertGreaterThan($b['tie_breaker'], $a['tie_breaker']);
    }

    public static function clockwiseProvider(): array
    {
        return [
            'from the middle'      => [[11, 22, 33, 44], 22, [33, 44, 11]],
            'from the last player' => [[11, 22, 33, 44], 44, [11, 22, 33]],
            'two players'          => [[11, 22], 11, [22]],
            'IDs as strings'       => [['11', '22', '33'], 33, [11, 22]],
            'unknown player'       => [[11, 22], 99, []],
        ];
    }

    #[DataProvider('clockwiseProvider')]
    public function testClockwiseFrom(array $order, int $start, array $expected): void
    {
        $this->assertSame($expected, Rules::clockwiseFrom($order, $start));
    }
}
