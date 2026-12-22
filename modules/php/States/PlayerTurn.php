<?php
declare(strict_types=1);

namespace Bga\Games\linko\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\linko\Game;

class PlayerTurn extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game,
            id: 10,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must play card(s)'),
            descriptionMyTurn: clienttranslate('${you} must play card(s)'),
        );
    }

    public function getArgs(): array
    {
        $playerId = (int) $this->game->getActivePlayerId();
        return [
            'hand'   => $this->game->cards->getCardsInLocation('hand', $playerId),
            'player' => $playerId,
        ];
    }

    #[PossibleAction]
    public function actPlayCard(string $selectedCards, int $activePlayerId, array $args): string
    {
        $selectedCards = json_decode($selectedCards, true);
        if (empty($selectedCards)) {
            throw new UserException(clienttranslate('You must play at least one card'));
        }

        // Validate the selection against the server's copy of the hand: only the
        // card IDs are taken from the client, never the card types.
        $hand          = $args['hand'];
        $selectedIds   = array_unique(array_map('intval', array_column($selectedCards, 'id')));
        $selectedCards = [];
        foreach ($selectedIds as $cardId) {
            if (!isset($hand[$cardId])) {
                throw new UserException(clienttranslate('Invalid card choice'));
            }
            $selectedCards[] = $hand[$cardId];
        }

        // Validate: all cards must be the same type, jokers (type 14) are wild
        $nonJokers = array_filter($selectedCards, fn($c) => intval($c['type']) !== 14);
        $types     = array_unique(array_column($nonJokers, 'type'));
        if (count($types) > 1) {
            throw new UserException(clienttranslate('All played cards must be the same number'));
        }

        // Place cards in the next empty row
        $rowIdx  = $this->game->getNextPlayTableRowIdx($activePlayerId);
        $this->game->cards->moveCards($selectedIds, 'playertable' . $rowIdx, $activePlayerId);
        $this->game->playerStats->inc('cards_stacked', count($selectedCards), $activePlayerId);

        // Notify all players
        $cardLabels = array_map(fn($c) => $c['type'] == 14 ? 'X' : (string)$c['type'], $selectedCards);
        $this->notify->all('cardPlayed', clienttranslate('${player_name} plays: ${card_list}'), [
            'player_id'   => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
            'count'       => count($selectedCards),
            'card_list'   => implode(', ', $cardLabels),
            'cards'       => $selectedCards,
            'row_idx'     => $rowIdx,
        ]);

        // If the player played their last cards, end their turn immediately — no snatching
        $remainingHand = $this->game->cards->getCardsInLocation('hand', $activePlayerId);
        if (empty($remainingHand)) {
            return NextPlayer::class;
        }

        $this->globals->set('played_cards', $selectedCards);
        $this->globals->set('shadowluxxed', 0);

        // The Duel: abluxx from the Shadow Display first
        if ($this->game->isDuel()) {
            $options = $this->game->getShadowluxxOptions($selectedCards);
            if (count($options) > 1) {
                return ShadowluxxChoice::class;
            }
            if (count($options) === 1) {
                $this->game->shadowluxx($activePlayerId, $options[0]['value']);
            }
        }

        return $this->game->resolveSnatchesAfterPlay($activePlayerId);
    }

    function zombie(int $playerId): string
    {
        $args  = $this->getArgs();
        $cards = array_values($args['hand']);
        if (empty($cards)) {
            return NextPlayer::class;
        }
        // Play the first card available
        $card = $cards[0];
        return $this->actPlayCard(json_encode([$card]), $playerId, $args);
    }
}
