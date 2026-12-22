<?php
declare(strict_types=1);

namespace Bga\Games\linko\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\linko\Game;

/**
 * State 15 — The Duel: the played cards can abluxx more than one set of cards from
 * the Shadow Display, so the active player picks (only) one of them.
 */
class ShadowluxxChoice extends GameState
{
    function __construct(protected Game $game)
    {
        parent::__construct($game,
            id: 15,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} must choose which cards to abluxx from the Shadow Display'),
            descriptionMyTurn: clienttranslate('${you} must choose which cards to abluxx from the Shadow Display'),
        );
    }

    public function getArgs(): array
    {
        return [
            'options' => $this->game->getShadowluxxOptions($this->globals->get('played_cards', [])),
        ];
    }

    #[PossibleAction]
    public function actShadowluxx(int $value, int $activePlayerId): string
    {
        $this->game->shadowluxx($activePlayerId, $value);
        return $this->game->resolveSnatchesAfterPlay($activePlayerId);
    }

    function zombie(int $playerId): string
    {
        $options = $this->getArgs()['options'];
        return $this->actShadowluxx($options[0]['value'], $playerId);
    }
}
