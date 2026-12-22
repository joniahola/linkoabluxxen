<?php
declare(strict_types=1);

namespace Bga\Games\linko\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\linko\Game;

/**
 * State 50 — base game only: the active player couldn't abluxx from anyone, so they
 * may draw exactly one card from the pool or the deck before their turn ends.
 */
class NoAbluxxDraw extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game,
            id: 50,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} couldn\'t abluxx and may draw one card'),
            descriptionMyTurn: clienttranslate('${you} couldn\'t abluxx: you may draw one card from the pool or the deck'),
        );
    }

    public function getArgs(): array
    {
        return [
            'deck_count' => $this->game->getDeckCount(),
        ];
    }

    /** Draw one card: $cardId from the pool, or 0 for the deck. */
    #[PossibleAction]
    public function actDrawCard(int $cardId, int $activePlayerId): string
    {
        $this->game->drawCard($activePlayerId, $cardId);
        $this->game->playerStats->inc('optional_draws', 1, $activePlayerId);
        $this->game->replenishPool();
        return NextPlayer::class;
    }

    #[PossibleAction]
    public function actSkipDraw(int $activePlayerId): string
    {
        $this->notify->all('drawSkipped', clienttranslate('${player_name} ends their turn without drawing'), [
            'player_id'   => $activePlayerId,
            'player_name' => $this->game->getPlayerNameById($activePlayerId),
        ]);
        return NextPlayer::class;
    }

    function zombie(int $playerId): string
    {
        return $this->actSkipDraw($playerId);
    }
}
