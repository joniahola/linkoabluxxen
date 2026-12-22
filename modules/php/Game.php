<?php
/**
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * LinkoAbluxxen implementation : © Joni Ahola aholanjoni@gmail.com
 */
declare(strict_types=1);

namespace Bga\Games\linko;

use Bga\Games\linko\States\ActivePlayerSnatch;
use Bga\Games\linko\States\NextPlayer;
use Bga\Games\linko\States\NoAbluxxDraw;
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

    public const JOKER            = 14;
    public const POOL_SIZE        = 6;
    /** The Duel (2 players): size of the Shadow Display. */
    public const SHADOW_SIZE      = 13;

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
            clienttranslate('Shadow Display'),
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
                // Only the count: other players' hand cards are hidden information
                'hand_count'   => intval($this->cards->countCardInLocation('hand', (int)$playerId)),
                'playertables' => $this->getPlayerStackRows((int)$playerId),
            ];
        }

        $result['pool']          = $this->cards->getCardsInLocation('pool');
        $result['discard_top']   = $this->cards->getCardOnTop('discardpile');
        $result['discard_count'] = intval($this->cards->countCardInLocation('discardpile'));
        $result['deck_count']    = $this->getDeckCount();
        $result['variant']       = $this->getVariant();
        $result['is_duel']       = $this->isDuel();
        $result['shadow']        = array_values($this->cards->getCardsInLocation('shadow'));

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
            'shadowluxxes',
        ], 0);

        // Create cards: 8 of each number 1-13, 5 jokers (type 14)
        $cards = [];
        foreach (array_keys(self::$CARD_TYPES) as $type) {
            $cards[] = ['type' => $type, 'type_arg' => $type, 'nbr' => ($type === 14 ? 5 : 8)];
        }
        $this->cards->createCards($cards, 'deck', 0);

        if (count($players) === 2) {
            // The Duel: both players get 2 jokers, then 11 more cards
            $jokerIds = array_keys($this->cards->getCardsOfTypeInLocation(self::JOKER, null, 'deck'));
            foreach (array_keys($players) as $i => $playerId) {
                $this->cards->moveCards(array_slice($jokerIds, $i * 2, 2), 'hand', (int)$playerId);
            }
            $handSize = 11;
        } else {
            $handSize = 13;
        }

        $this->cards->shuffle('deck');
        foreach ($players as $playerId => $player) {
            $this->cards->pickCardsForLocation($handSize, 'deck', 'hand', (int)$playerId);
        }

        // Reveal 6 cards to pool (card row)
        $this->cards->pickCardsForLocation(self::POOL_SIZE, 'deck', 'pool', 0);

        // The Duel: the Shadow Display is dealt after the pool, because the 13s and
        // jokers revealed for it are placed on the pool's cards
        if (count($players) === 2) {
            $this->refillShadow(false);
        }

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
        // A group of cards in the pool (The Duel) is drawn as one card
        $cards   = array_values($this->getPoolGroup($pool, $pool[$cardId]));
        $cardIds = array_map(fn($c) => intval($c['id']), $cards);
        $this->cards->moveCards($cardIds, 'hand', $playerId);

        $this->notify->all('cardDrawn', clienttranslate('${player_name} draws ${card_name} from the pool'), [
            'player_id'   => $playerId,
            'player_name' => $playerName,
            'card_name'   => implode(' + ', array_map(fn($c) => $this->getCardLabel($c), $cards)),
            'from_pool'   => true,
            'cards'       => $cards,
            'deck_count'  => $this->getDeckCount(),
        ]);
        $this->playerStats->inc('cards_drawn_from_pool', 1, $playerId);
    }

    public function getCardLabel(array $card): string
    {
        return intval($card['type']) === self::JOKER ? 'X' : (string)$card['type'];
    }

    // -------------------------------------------------------------------------
    // The Duel (2 players): Shadow Display and pool groups
    // -------------------------------------------------------------------------

    public function isDuel(): bool
    {
        return count($this->loadPlayersBasicInfos()) === 2;
    }

    /**
     * Pool cards with location_arg 0 are single cards. A group's cards all share
     * the group's base card ID as their location_arg.
     */
    public function getPoolGroup(array $pool, array $card): array
    {
        $groupId = intval($card['location_arg']);
        if ($groupId === 0) {
            return [$card];
        }
        return array_filter($pool, fn($c) => intval($c['location_arg']) === $groupId);
    }

    /** Pool card ID => group ID (its own ID for single cards), for the client. */
    public function getPoolGroupMap(): array
    {
        $map = [];
        foreach ($this->cards->getCardsInLocation('pool') as $card) {
            $groupId = intval($card['location_arg']);
            $map[intval($card['id'])] = $groupId === 0 ? intval($card['id']) : $groupId;
        }
        return $map;
    }

    /**
     * Puts a 13 or a joker revealed for the Shadow Display on top of the lowest single
     * card in the pool, creating a group. If the pool has no single card, the card is
     * added to the pool on its own (open rule question, see misc/rules.md).
     */
    private function addToPoolGroup(array $card): void
    {
        $lowest = null;
        foreach ($this->cards->getCardsInLocation('pool') as $poolCard) {
            if (intval($poolCard['location_arg']) !== 0) {
                continue;
            }
            $value = $this->getRowEffectiveValue([$poolCard]);
            if ($lowest === null || $value < $lowest['value']
                || ($value === $lowest['value'] && intval($poolCard['id']) < $lowest['id'])) {
                $lowest = ['id' => intval($poolCard['id']), 'value' => $value];
            }
        }

        if ($lowest === null) {
            $this->cards->moveCard(intval($card['id']), 'pool', 0);
            return;
        }
        $this->cards->moveCard($lowest['id'], 'pool', $lowest['id']);
        $this->cards->moveCard(intval($card['id']), 'pool', $lowest['id']);
    }

    /**
     * Refills the Shadow Display to 13 cards from the deck. 13s and jokers go to the
     * pool instead, and another card is revealed in their place.
     */
    public function refillShadow(bool $notify = true): void
    {
        $shadowCards = [];
        $poolCards   = [];
        $shadowCount = intval($this->cards->countCardInLocation('shadow'));

        while ($shadowCount < self::SHADOW_SIZE && $this->getDeckCount() > 0) {
            $card = $this->cards->pickCardForLocation('deck', 'shadow', 0);
            if (intval($card['type']) >= 13) {
                $this->addToPoolGroup($card);
                $poolCards[] = $this->cards->getCard(intval($card['id']));
            } else {
                $shadowCards[] = $card;
                $shadowCount++;
            }
        }

        if (!$notify || (empty($shadowCards) && empty($poolCards))) {
            return;
        }
        $message = empty($poolCards)
            ? ''
            : clienttranslate('13s and jokers revealed for the Shadow Display go to the pool: ${card_list}');
        $this->notify->all('shadowRefilled', $message, [
            'shadow_cards' => $shadowCards,
            'pool_cards'   => $poolCards,
            'pool_groups'  => $this->getPoolGroupMap(),
            'card_list'    => implode(', ', array_map(fn($c) => $this->getCardLabel($c), $poolCards)),
            'deck_count'   => $this->getDeckCount(),
        ]);
    }

    /**
     * Sets of Shadow Display cards the played cards can abluxx: a value with exactly
     * as many cards as were played (open rule question) and lower than the played value.
     * Returns a list of ['value' => int, 'card_ids' => int[]].
     */
    public function getShadowluxxOptions(array $playedCards): array
    {
        $playedCount = count($playedCards);
        $playedValue = $this->getRowEffectiveValue($playedCards);

        $byValue = [];
        foreach ($this->cards->getCardsInLocation('shadow') as $card) {
            $byValue[intval($card['type'])][] = intval($card['id']);
        }
        ksort($byValue);

        $options = [];
        foreach ($byValue as $value => $cardIds) {
            if (count($cardIds) === $playedCount && $playedValue > $value) {
                $options[] = ['value' => $value, 'card_ids' => $cardIds];
            }
        }
        return $options;
    }

    /** Takes the Shadow Display's cards of the given value into the player's hand, then refills it. */
    public function shadowluxx(int $playerId, int $value): void
    {
        $playedCards = $this->globals->get('played_cards', []);
        $option = null;
        foreach ($this->getShadowluxxOptions($playedCards) as $candidate) {
            if ($candidate['value'] === $value) {
                $option = $candidate;
            }
        }
        if ($option === null) {
            throw new UserException(clienttranslate('You can\'t abluxx these cards from the Shadow Display'));
        }

        $cards = array_values($this->cards->getCards($option['card_ids']));
        $this->cards->moveCards($option['card_ids'], 'hand', $playerId);
        $this->globals->set('shadowluxxed', 1);
        $this->playerStats->inc('shadowluxxes', 1, $playerId);

        $this->notify->all('shadowluxxed', clienttranslate('${player_name} abluxxes ${count} × ${card_name} from the Shadow Display'), [
            'player_id'   => $playerId,
            'player_name' => $this->getPlayerNameById($playerId),
            'count'       => count($cards),
            'card_name'   => (string)$value,
            'cards'       => $cards,
        ]);

        $this->refillShadow();
    }

    /**
     * After the played cards were compared with the Shadow Display (The Duel), compares
     * them with the other players' displays and returns the next state.
     */
    public function resolveSnatchesAfterPlay(int $activePlayerId): string
    {
        $playedCards = $this->globals->get('played_cards', []);
        $snatches    = $this->computeSnatches($activePlayerId, $playedCards);

        if (!empty($snatches)) {
            $this->globals->set('pending_snatches', $snatches);
            $this->globals->set('snatch_idx', 0);
            $this->globals->set('original_active_player', $activePlayerId);
            $this->globals->set('robbed_player_id', $snatches[0]['player_id']);
            return ActivePlayerSnatch::class;
        }

        if ($this->isGameOver()) {
            return NextPlayer::class;
        }

        // Base game: a player who couldn't abluxx (from anyone, the Shadow Display
        // included) may draw one card
        $shadowluxxed = intval($this->globals->get('shadowluxxed', 0)) === 1;
        if (!$shadowluxxed && $this->getVariant() === self::VARIANT_BASE && $this->canDraw()) {
            return NoAbluxxDraw::class;
        }

        return NextPlayer::class;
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
        // Counts cards, not groups (open rule question for The Duel)
        $poolCount = intval($this->cards->countCardInLocation('pool'));
        $toAdd     = min(self::POOL_SIZE - $poolCount, $this->getDeckCount());
        if ($toAdd <= 0) {
            return;
        }
        $newCards = $this->cards->pickCardsForLocation($toAdd, 'deck', 'pool', 0);
        $this->notify->all('poolReplenished', '', [
            'cards'       => array_values($newCards),
            'pool_groups' => $this->getPoolGroupMap(),
            'deck_count'  => $this->getDeckCount(),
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
