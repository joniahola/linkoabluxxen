<?php
/**
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * LinkoAbluxxen implementation : © Joni Ahola aholanjoni@gmail.com
 */
declare(strict_types=1);

namespace Bga\Games\linko;

use Bga\Games\linko\States\PlayerTurn;
use Bga\GameFramework\Components\Deck;
use Bga\GameFramework\UserException;

class Game extends \Bga\GameFramework\Table
{
    /** Game option id for the rules variant (see gameoptions.json). */
    public const OPTION_VARIANT   = 100;
    public const VARIANT_BASE     = 1;
    public const VARIANT_ADVANCED = 2;
    public const VARIANT_EXPERT   = 3;

    public static array $CARD_TYPES;
    public Deck $cards;

    public function __construct()
    {
        parent::__construct();
        $this->initGameStateLabels([]);
        $this->cards = $this->deckFactory->createDeck('card');

        self::$CARD_TYPES = [
            1  => ['card_name' => clienttranslate('1')],
            2  => ['card_name' => clienttranslate('2')],
            3  => ['card_name' => clienttranslate('3')],
            4  => ['card_name' => clienttranslate('4')],
            5  => ['card_name' => clienttranslate('5')],
            6  => ['card_name' => clienttranslate('6')],
            7  => ['card_name' => clienttranslate('7')],
            8  => ['card_name' => clienttranslate('8')],
            9  => ['card_name' => clienttranslate('9')],
            10 => ['card_name' => clienttranslate('10')],
            11 => ['card_name' => clienttranslate('11')],
            12 => ['card_name' => clienttranslate('12')],
            13 => ['card_name' => clienttranslate('13')],
            14 => ['card_name' => clienttranslate('X')],
        ];
    }

    /**
     * Never called. Lists the strings that linko.js translates with _() so that
     * BGA's translation extraction picks them up from clienttranslate().
     */
    private function jsTranslatableStrings(): array
    {
        return [
            clienttranslate('card(s) from'),
            clienttranslate('cards in hand'),
            clienttranslate('remaining'),
            clienttranslate('All cards must be the same number — Clear selection'),
            clienttranslate('Clear'),
            clienttranslate('Discard and draw'),
            clienttranslate('Discard'),
            clienttranslate('Draw from deck'),
            clienttranslate('My hand'),
            clienttranslate('Pick up'),
            clienttranslate('Play'),
            clienttranslate('Pool'),
            clienttranslate('Skip'),
            clienttranslate('Take'),
            clienttranslate('You'),
            clienttranslate('cards in deck'),
            clienttranslate('Draw deck'),
            clienttranslate('Discard pile'),
            clienttranslate('End turn without drawing'),
        ];
    }

    public function getGameProgression()
    {
        $totalCards = 109;
        $playedCards = 0;
        foreach ($this->loadPlayersBasicInfos() as $playerId => $player) {
            for ($i = 0; $i < 109; $i++) {
                $playedCards += count($this->cards->getCardsInLocation('playertable' . $i, (int)$playerId));
            }
        }
        return min(99, intval($playedCards / $totalCards * 100));
    }

    public function upgradeTableDb($from_version) {}

    protected function getAllDatas(): array
    {
        $result = [];
        $currentPlayerId = (int) $this->getCurrentPlayerId();

        $result['players'] = $this->getCollectionFromDb(
            "SELECT `player_id` `id`, `player_score` `score`, `player_name`, `player_no` FROM `player`"
        );
        $result['card_types'] = self::$CARD_TYPES;

        $result['current_player'] = [
            'id'          => $currentPlayerId,
            'hand'        => $this->cards->getCardsInLocation('hand', $currentPlayerId),
            'playertables' => $this->getPlayerStackRows($currentPlayerId),
        ];

        $result['players_hands'] = [];
        foreach ($result['players'] as $playerId => $player) {
            $result['players_hands'][$playerId] = [
                'name'        => $player['player_name'],
                'hand'        => $this->cards->getCardsInLocation('hand', (int)$playerId),
                'playertables' => $this->getPlayerStackRows((int)$playerId),
            ];
        }

        $result['pool']          = $this->cards->getCardsInLocation('pool');
        $result['discard_top']   = $this->cards->getCardOnTop('discardpile');
        $result['discard_count'] = intval($this->cards->countCardInLocation('discardpile'));
        $result['deck_count']    = $this->getDeckCount();
        $result['variant']       = $this->getVariant();

        $pending = $this->globals->get('pending_snatches', []);
        $idx     = intval($this->globals->get('snatch_idx', 0));
        $result['current_snatch'] = (!empty($pending) && isset($pending[$idx])) ? $pending[$idx] : null;

        return $result;
    }

    protected function setupNewGame($players, $options = [])
    {
        $gameinfos     = $this->getGameinfos();
        $defaultColors = $gameinfos['player_colors'];

        $queryValues = [];
        foreach ($players as $playerId => $player) {
            $queryValues[] = vsprintf("('%s', '%s', '%s', '%s', '%s')", [
                $playerId,
                array_shift($defaultColors),
                $player['player_canal'],
                addslashes($player['player_name']),
                addslashes($player['player_avatar']),
            ]);
        }

        static::DbQuery(sprintf(
            "INSERT INTO player (player_id, player_color, player_canal, player_name, player_avatar) VALUES %s",
            implode(',', $queryValues)
        ));

        $this->reattributeColorsBasedOnPreferences($players, $gameinfos['player_colors']);
        $this->reloadPlayersBasicInfos();

        $this->playerStats->init([
            'cards_stacked',
            'snatches_taken',
            'snatches_declined',
            'cards_drawn_from_pool',
            'optional_draws',
        ], 0);

        // Create cards: 8 of each number 1-13, 5 jokers (type 14)
        $cards = [];
        foreach (array_keys(self::$CARD_TYPES) as $type) {
            $cards[] = ['type' => $type, 'type_arg' => $type, 'nbr' => ($type === 14 ? 5 : 8)];
        }
        $this->cards->createCards($cards, 'deck', 0);
        $this->cards->shuffle('deck');

        // Deal 13 cards per player
        foreach ($players as $playerId => $player) {
            $this->cards->pickCardsForLocation(13, 'deck', 'hand', (int)$playerId);
        }

        // Reveal 6 cards to pool (card row)
        $this->cards->pickCardsForLocation(6, 'deck', 'pool', 0);

        $this->activeNextPlayer();
        return PlayerTurn::class;
    }

    // -------------------------------------------------------------------------
    // Public helpers used by State classes
    // -------------------------------------------------------------------------

    /** Rules variant chosen in the table options (base, advanced or expert). */
    public function getVariant(): int
    {
        return $this->tableOptions->get(self::OPTION_VARIANT) ?? self::VARIANT_BASE;
    }

    public function getDeckCount(): int
    {
        return intval($this->cards->countCardInLocation('deck'));
    }

    /** True when there is at least one card left to draw from the deck or the pool. */
    public function canDraw(): bool
    {
        return $this->getDeckCount() > 0 || intval($this->cards->countCardInLocation('pool')) > 0;
    }

    /**
     * Moves one card into the player's hand: from the deck when $cardId is 0,
     * otherwise the given pool card. Does not refill the pool.
     */
    public function drawCard(int $playerId, int $cardId): void
    {
        $playerName = $this->getPlayerNameById($playerId);

        if ($cardId === 0) {
            if ($this->getDeckCount() === 0) {
                throw new UserException(clienttranslate('The draw deck is empty'));
            }
            $card = $this->cards->pickCardForLocation('deck', 'hand', $playerId);

            // Only the drawing player sees the card; the others see a face-down draw
            $this->notify->player($playerId, 'cardDrawnPrivate', '', ['card' => $card]);
            $this->notify->all('cardDrawn', clienttranslate('${player_name} draws a card from the deck'), [
                'player_id'   => $playerId,
                'player_name' => $playerName,
                'from_pool'   => false,
                'card'        => null,
                'deck_count'  => $this->getDeckCount(),
            ]);
            return;
        }

        $pool = $this->cards->getCardsInLocation('pool');
        if (!isset($pool[$cardId])) {
            throw new UserException(clienttranslate('That card is not in the pool'));
        }
        $card = $pool[$cardId];
        $this->cards->moveCard($cardId, 'hand', $playerId);

        $this->notify->all('cardDrawn', clienttranslate('${player_name} draws ${card_name} from the pool'), [
            'player_id'   => $playerId,
            'player_name' => $playerName,
            'card_name'   => $card['type'] == 14 ? 'X' : (string)$card['type'],
            'from_pool'   => true,
            'card'        => $card,
            'deck_count'  => $this->getDeckCount(),
        ]);
        $this->playerStats->inc('cards_drawn_from_pool', 1, $playerId);
    }

    public function getPlayerStackRows(int $playerId): array
    {
        $rows = [];
        for ($i = 0; $i < 109; $i++) {
            $rows[$i] = array_values($this->cards->getCardsInLocation('playertable' . $i, $playerId));
        }
        return $rows;
    }

    /** Returns highest row index that has cards, or -1 if stack is empty. */
    public function getTopStackRowIdx(int $playerId): int
    {
        $top = -1;
        for ($i = 0; $i < 109; $i++) {
            if (!empty($this->cards->getCardsInLocation('playertable' . $i, $playerId))) {
                $top = $i;
            }
        }
        return $top;
    }

    /** Returns the next empty row index to play into. */
    public function getNextPlayTableRowIdx(int $playerId): int
    {
        for ($i = 0; $i < 109; $i++) {
            if (empty($this->cards->getCardsInLocation('playertable' . $i, $playerId))) {
                return $i;
            }
        }
        return 108;
    }

    /**
     * Effective value of a set of cards: the number card type, or 15 if all jokers (beats 13).
     */
    public function getRowEffectiveValue(array $cards): int
    {
        foreach ($cards as $c) {
            if (intval($c['type']) !== 14) {
                return intval($c['type']);
            }
        }
        return 15; // all jokers
    }

    /**
     * Returns player IDs in clockwise order starting AFTER $startPlayerId.
     */
    public function getClockwisePlayersFrom(int $startPlayerId): array
    {
        $rows = $this->getObjectListFromDB(
            "SELECT player_id, player_no FROM player ORDER BY player_no"
        );
        $ids      = array_column($rows, 'player_id');
        $startIdx = array_search((string)$startPlayerId, $ids);
        if ($startIdx === false) {
            return [];
        }
        return array_map('intval', array_merge(
            array_slice($ids, $startIdx + 1),
            array_slice($ids, 0, $startIdx)
        ));
    }

    /**
     * Returns array of snatch targets (clockwise from active player).
     * Each entry: ['player_id', 'row_idx', 'card_ids', 'card_count'].
     */
    public function computeSnatches(int $activePlayerId, array $playedCards): array
    {
        $playedCount = count($playedCards);
        $playedValue = $this->getRowEffectiveValue($playedCards);
        $expert      = $this->getVariant() === self::VARIANT_EXPERT;

        $snatches = [];
        foreach ($this->getClockwisePlayersFrom($activePlayerId) as $otherId) {
            $rowIdx = $this->getTopStackRowIdx($otherId);
            if ($rowIdx < 0) {
                continue;
            }

            $topRow = array_values($this->cards->getCardsInLocation('playertable' . $rowIdx, $otherId));
            if (empty($topRow) || count($topRow) !== $playedCount) {
                continue;
            }

            $rowValue = $this->getRowEffectiveValue($topRow);
            // Lone jokers (value 15) can't normally be beaten. In the expert variant,
            // 1s beat both 13s and lone jokers.
            $beats = $playedValue > $rowValue
                || ($expert && $playedValue === 1 && $rowValue >= 13);
            if ($beats) {
                $snatches[] = [
                    'player_id'  => $otherId,
                    'row_idx'    => $rowIdx,
                    'card_ids'   => array_column($topRow, 'id'),
                    'card_count' => count($topRow),
                ];
            }
        }

        return $snatches;
    }

    /** Refill pool up to 6 cards from deck and notify. */
    public function replenishPool(): void
    {
        $poolCount = count($this->cards->getCardsInLocation('pool'));
        $deckCount = count($this->cards->getCardsInLocation('deck'));
        $toAdd     = min(6 - $poolCount, $deckCount);
        if ($toAdd <= 0) {
            return;
        }
        $newCards = $this->cards->pickCardsForLocation($toAdd, 'deck', 'pool', 0);
        $this->notify->all('poolReplenished', '', [
            'cards'      => array_values($newCards),
            'deck_count' => $this->getDeckCount(),
        ]);
    }

    /**
     * Game end: any player has 0 hand cards, OR pool AND deck both empty.
     */
    public function isGameOver(): bool
    {
        foreach ($this->loadPlayersBasicInfos() as $playerId => $player) {
            if (count($this->cards->getCardsInLocation('hand', (int)$playerId)) === 0) {
                return true;
            }
        }
        $poolEmpty = count($this->cards->getCardsInLocation('pool')) === 0;
        $deckEmpty = count($this->cards->getCardsInLocation('deck')) === 0;
        return $poolEmpty && $deckEmpty;
    }

    // -------------------------------------------------------------------------
    // Debug helpers (studio only)
    // -------------------------------------------------------------------------

    public function debug_clearAllCards(): void
    {
        $this->cards->deleteCardsInLocation('deck');
        $this->cards->deleteCardsInLocation('hand');
        $this->cards->deleteCardsInLocation('pool');
        $this->cards->deleteCardsInLocation('discardpile');
        for ($i = 0; $i < 109; $i++) {
            $this->cards->deleteCardsInLocation('playertable' . $i);
        }
    }

    public function debug_goToState(int $state = 10): void
    {
        $this->gamestate->jumpToState($state);
    }

    public function debug_playAutomatically(int $moves = 50): void
    {
        $count = 0;
        while (intval($this->gamestate->getCurrentMainStateId()) < 99 && $count < $moves) {
            $count++;
            foreach ($this->gamestate->getActivePlayerList() as $playerId) {
                $this->gamestate->runStateClassZombie(
                    $this->gamestate->getCurrentState((int)$playerId),
                    (int)$playerId
                );
            }
        }
    }
}
