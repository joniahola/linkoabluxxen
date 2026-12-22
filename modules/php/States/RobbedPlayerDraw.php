<?php
declare(strict_types=1);

namespace Bga\Games\linko\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\linko\Game;

/**
 * State 40 — Robbed player draws replacement cards one at a time from the pool or deck.
 */
class RobbedPlayerDraw extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game,
            id: 40,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must draw replacement card(s)'),
            descriptionMyTurn: clienttranslate('${you} must draw ${draw_count} more card(s) — click pool or deck'),
        );
    }

    public function getArgs(): array
    {
        return [
            'draw_count' => intval($this->globals->get('draw_count', 0)),
            'deck_count' => $this->game->getDeckCount(),
        ];
    }

    /**
     * Draw one card. Pass $cardId from the pool, or 0 to draw from the deck.
     */
    #[PossibleAction]
    public function actDrawCard(int $cardId, int $activePlayerId): string
    {
        $drawCount = intval($this->globals->get('draw_count', 0));
        if ($drawCount <= 0) {
            throw new UserException(clienttranslate('No cards to draw'));
        }

        // Deck and pool both empty: the remaining draws are lost (and the game ends)
        if (!$this->game->canDraw()) {
            $this->globals->set('draw_count', 0);
            return AdvanceSnatch::class;
        }

        $this->game->drawCard($activePlayerId, $cardId);

        $drawCount--;
        if ($drawCount > 0 && $this->game->canDraw()) {
            $this->globals->set('draw_count', $drawCount);
            return static::class;
        }

        $this->globals->set('draw_count', 0);
        return AdvanceSnatch::class;
    }

    function zombie(int $playerId): string
    {
        $deckCards = $this->game->cards->getCardsInLocation('deck');
        if (empty($deckCards)) {
            $poolCards = $this->game->cards->getCardsInLocation('pool');
            if (!empty($poolCards)) {
                return $this->actDrawCard((int) array_key_first($poolCards), $playerId);
            }
        }
        return $this->actDrawCard(0, $playerId);
    }
}
