import { describe, expect, it } from "vitest";
import { card, createGame, flush, gamedatas, setupGame, tableRows } from "./harness.js";

const X = 14;

/** Game with the current player's hand stock and a pool, without running setup(). */
async function gameWithStocks(overrides = {}) {
  const game = await setupGame(gamedatas(), overrides);
  game.statusBar.removeActionButtons();
  return game;
}

// ---------------------------------------------------------------------------
// setup()
// ---------------------------------------------------------------------------

describe("setup", () => {
  it("shows the discard pile, the draw deck and the pool in one row, in that order", async () => {
    await setupGame(gamedatas());

    const ids = [...document.querySelectorAll("#pool_area > .lnk-card-stock-wrap > div")].map((el) => el.id);
    expect(ids).toEqual(["discard", "drawdeck", "pool"]);
  });

  it("shows the draw deck's card count", async () => {
    const game = await setupGame(gamedatas({ deck_count: 64 }));

    expect(game.deckStock.getCardNumber()).toBe(64);
  });

  it("shows only the top card of the discard pile", async () => {
    const top = card(70, 9);
    const game = await setupGame(gamedatas({ discard_top: top, discard_count: 5 }));

    expect(game.discardStock.topCard).toEqual(top);
    expect(game.discardStock.getCardNumber()).toBe(5);
  });

  it("has no Shadow Display with 3 or more players", async () => {
    await setupGame(gamedatas());

    expect(document.getElementById("shadow_area")).toBeNull();
  });

  it("puts the Shadow Display's cards in one slot per value in The Duel", async () => {
    const players = {
      1: { id: "1", name: "Me", player_no: "1" },
      2: { id: "2", name: "Lisa", player_no: "2" },
    };
    const shadow = [card(10, 3), card(11, 3), card(12, 8)];
    const game = await setupGame(gamedatas({ players, is_duel: true, shadow }));

    expect(document.querySelectorAll(".lnk-shadow-slot")).toHaveLength(12);
    expect(game.shadowStocks[3].ids()).toEqual([10, 11]);
    expect(game.shadowStocks[8].ids()).toEqual([12]);
    expect(document.getElementById("shadow_val_3").children).toHaveLength(2);
  });

  it("uses only hand counts for the score, hand counters and badges", async () => {
    const data = gamedatas();
    data.players_hands[2].hand_count = 4;
    data.players_hands[2].playertables = tableRows({ 0: [card(80, 5), card(81, 5)], 1: [card(82, 9)] });
    const game = await setupGame(data);

    expect(game._playerStats[2]).toEqual({ hand: 4, table: 3 });
    expect(game.scoreCounters[2].value).toBe(-1);
    expect(game._handCtr_2.value).toBe(4);
    expect(document.getElementById("2_hand_count_badge").textContent).toBe("(4 cards in hand)");
  });

  it("shows a pool group as overlapping cards next to its base card", async () => {
    // Group 20: a 2 with a 13 and a joker on top; plus single cards 9 and 5
    const pool = {
      20: card(20, 2, 20),
      21: card(21, 13, 20),
      22: card(22, X, 20),
      30: card(30, 9),
      31: card(31, 5),
    };
    const game = await setupGame(gamedatas({ pool }));

    const order = (id) => parseInt(game.poolStock.getCardElement({ id }).style.order);
    const stacked = (id) => game.poolStock.getCardElement({ id }).classList.contains("lnk-pool-stacked");

    // Sorted by the base card's value: group of 2, then 5, then 9
    expect([20, 21, 22, 31, 30].map(order)).toEqual([...[20, 21, 22, 31, 30].map(order)].sort((a, b) => a - b));
    expect(order(20)).toBeLessThan(order(21));
    expect([20, 21, 22, 30, 31].map(stacked)).toEqual([false, true, true, false, false]);
  });
});

// ---------------------------------------------------------------------------
// Draw deck clicks
// ---------------------------------------------------------------------------

describe("clicking the draw deck", () => {
  it.each(["NoAbluxxDraw", "RobbedPlayerDraw"])("draws from the deck in %s", async (state) => {
    const game = await gameWithStocks();
    game.gamedatas.gamestate = { name: state };

    document.getElementById("drawdeck").click();

    expect(game.bgaPerformAction).toHaveBeenCalledWith("actDrawCard", { cardId: 0 });
  });

  it("does nothing outside the draw states", async () => {
    const game = await gameWithStocks();
    game.gamedatas.gamestate = { name: "PlayerTurn" };

    document.getElementById("drawdeck").click();

    expect(game.bgaPerformAction).not.toHaveBeenCalled();
  });

  it("does nothing when it isn't my turn", async () => {
    const game = await gameWithStocks();
    game.gamedatas.gamestate = { name: "NoAbluxxDraw" };
    game.isCurrentPlayerActive.mockReturnValue(false);

    document.getElementById("drawdeck").click();

    expect(game.bgaPerformAction).not.toHaveBeenCalled();
  });

  it("does nothing when the deck is empty", async () => {
    const game = await setupGame(gamedatas({ deck_count: 0 }));
    game.gamedatas.gamestate = { name: "NoAbluxxDraw" };

    document.getElementById("drawdeck").click();

    expect(game.bgaPerformAction).not.toHaveBeenCalled();
  });
});

// ---------------------------------------------------------------------------
// Selecting cards to play
// ---------------------------------------------------------------------------

describe("hand selection", () => {
  const select = (game, types) =>
    game._onHandSelectionChange(types.map((type, i) => card(i + 1, type)));

  it.each([
    [[7], "Play 7"],
    [[5, 5, 5], "Play 3×5"],
    [[5, X, 5, 5], "Play 3×5 + X"],
    [[X, 9, X], "Play 9 + 2×X"],
    [[X, X], "Play 2×X"],
    [[X], "Play X"],
  ])("labels the play button for %j as %s", async (types, label) => {
    const game = await gameWithStocks();

    select(game, types);

    expect(game.statusBar.labels()).toEqual([label, "Clear"]);
  });

  it("refuses different numbers", async () => {
    const game = await gameWithStocks();

    select(game, [5, X, 6]);

    expect(game.statusBar.labels()).toEqual(["All cards must be the same number — Clear selection"]);
    game.statusBar.click("All cards must be the same number — Clear selection");
    expect(game.handStock.unselectAll).toHaveBeenCalled();
  });

  it("shows no buttons for an empty selection", async () => {
    const game = await gameWithStocks();

    select(game, []);

    expect(game.statusBar.labels()).toEqual([]);
  });

  it("sends the selected cards when playing", async () => {
    const game = await gameWithStocks();
    const selection = [card(1, 4), card(2, X)];

    game._onHandSelectionChange(selection);
    await game.statusBar.click("Play 4 + X");

    expect(game.bgaPerformAction).toHaveBeenCalledWith("actPlayCard", { selectedCards: JSON.stringify(selection) });
    await flush();
    expect(game.handStock.unselectAll).toHaveBeenCalled();
  });
});

// ---------------------------------------------------------------------------
// Action buttons per state
// ---------------------------------------------------------------------------

describe("action buttons", () => {
  it("offers drawing from the deck or ending the turn after a failed abluxx", async () => {
    const game = await gameWithStocks();

    game.onUpdateActionButtons("NoAbluxxDraw", { deck_count: 12 });

    expect(game.statusBar.labels()).toEqual(["Draw from deck", "End turn without drawing"]);
    game.statusBar.click("Draw from deck");
    expect(game.bgaPerformAction).toHaveBeenLastCalledWith("actDrawCard", { cardId: 0 });
    game.statusBar.click("End turn without drawing");
    expect(game.bgaPerformAction).toHaveBeenLastCalledWith("actSkipDraw", {});
  });

  it("hides the deck button when the deck is empty", async () => {
    const game = await gameWithStocks();

    game.onUpdateActionButtons("NoAbluxxDraw", { deck_count: 0 });

    expect(game.statusBar.labels()).toEqual(["End turn without drawing"]);
  });

  it("shows how many replacement cards are left to draw", async () => {
    const game = await gameWithStocks();

    game.onUpdateActionButtons("RobbedPlayerDraw", { draw_count: 2, deck_count: 30 });
    expect(game.statusBar.labels()).toEqual(["Draw from deck (2 remaining)"]);

    game.onUpdateActionButtons("RobbedPlayerDraw", { draw_count: 2, deck_count: 0 });
    expect(game.statusBar.labels()).toEqual([]);
  });

  it("lets me choose between Shadow Display sets and highlights them", async () => {
    const players = { 1: { id: "1", name: "Me", player_no: "1" }, 2: { id: "2", name: "Lisa", player_no: "2" } };
    const game = await setupGame(gamedatas({ players, is_duel: true }));
    const options = [
      { value: 3, card_ids: [10, 11] },
      { value: 6, card_ids: [12, 13] },
    ];

    game.onUpdateActionButtons("ShadowluxxChoice", { options });

    expect(game.statusBar.labels()).toEqual(["Take 2×3", "Take 2×6"]);
    expect(document.getElementById("shadow_val_3").classList).toContain("lnk-snatch-highlight");
    expect(document.getElementById("shadow_val_6").classList).toContain("lnk-snatch-highlight");

    game.statusBar.click("Take 2×6");
    expect(game.bgaPerformAction).toHaveBeenCalledWith("actShadowluxx", { value: 6 });

    game.onLeavingState("ShadowluxxChoice");
    expect(document.querySelectorAll(".lnk-snatch-highlight")).toHaveLength(0);
  });

  it("labels a single-card Shadow Display set without a count", async () => {
    const game = await gameWithStocks();

    game.onUpdateActionButtons("ShadowluxxChoice", { options: [{ value: 4, card_ids: [10] }] });

    expect(game.statusBar.labels()).toEqual(["Take 4"]);
  });

  it("shows no buttons to other players", async () => {
    const game = await gameWithStocks();
    game.isCurrentPlayerActive.mockReturnValue(false);

    game.onUpdateActionButtons("NoAbluxxDraw", { deck_count: 12 });

    expect(game.statusBar.labels()).toEqual([]);
  });

  it.each(["NoAbluxxDraw", "RobbedPlayerDraw"])("makes the pool clickable in %s", async (state) => {
    const game = await setupGame(gamedatas({ pool: { 30: card(30, 9) } }));

    game.onEnteringState(state, {});
    expect(game.poolStock.setSelectionMode).toHaveBeenLastCalledWith("single");
    game.poolStock.onSelectionChange([card(30, 9)]);
    expect(game.bgaPerformAction).toHaveBeenCalledWith("actDrawCard", { cardId: "30" });

    game.onLeavingState(state);
    expect(game.poolStock.setSelectionMode).toHaveBeenLastCalledWith("none");
    expect(game.poolStock.onSelectionChange).toBeNull();
  });
});

// ---------------------------------------------------------------------------
// Notifications
// ---------------------------------------------------------------------------

describe("notifications", () => {
  it("cardDrawn: I draw a pool group, all of it goes to my hand and the counter updates", async () => {
    const pool = { 20: card(20, 2, 20), 21: card(21, 13, 20), 30: card(30, 9) };
    const game = await setupGame(gamedatas({ pool }));
    game._playerStats[1].hand = 5;

    await game.notif_cardDrawn({
      args: { player_id: 1, from_pool: true, cards: [card(20, 2, 20), card(21, 13, 20)], deck_count: 40 },
    });

    expect(game.handStock.ids()).toEqual([20, 21]);
    expect(game.poolStock.ids()).toEqual([30]);
    expect(game._playerStats[1].hand).toBe(7);
    expect(game._poolGroups).toEqual({ 30: 30 });
    expect(game.deckStock.getCardNumber()).toBe(40);
    // The pool layout doesn't follow the cards into the hand
    const el = game.handStock.getCardElement({ id: 21 });
    expect(el.style.order).toBe("");
    expect(el.classList).not.toContain("lnk-pool-stacked");
  });

  it("cardDrawn: another player draws from the pool", async () => {
    const game = await setupGame(gamedatas({ pool: { 30: card(30, 9), 31: card(31, 5) } }));
    game._playerStats[2].hand = 3;

    await game.notif_cardDrawn({ args: { player_id: 2, from_pool: true, cards: [card(30, 9)], deck_count: 40 } });

    expect(game.poolStock.ids()).toEqual([31]);
    expect(game._playerStats[2].hand).toBe(4);
    expect(document.getElementById("2_hand_count_badge").textContent).toBe("(4 cards in hand)");
  });

  it("cardDrawn: another player draws from the deck", async () => {
    const game = await gameWithStocks();
    game._playerStats[2].hand = 3;

    await game.notif_cardDrawn({ args: { player_id: 2, from_pool: false, cards: null, deck_count: 39 } });

    expect(game._playerStats[2].hand).toBe(4);
    expect(game.deckStock.getCardNumber()).toBe(39);
  });

  it("cardDrawn + cardDrawnPrivate: my deck draw is counted once", async () => {
    const game = await gameWithStocks();
    game._playerStats[1].hand = 3;

    await game.notif_cardDrawn({ args: { player_id: 1, from_pool: false, cards: null, deck_count: 39 } });
    await game.notif_cardDrawnPrivate({ args: { card: card(55, 6) } });

    expect(game._playerStats[1].hand).toBe(4);
    expect(game.handStock.ids()).toEqual([55]);
  });

  it("cardsDiscarded: the number card ends up on top of the discard pile", async () => {
    const data = gamedatas();
    const row = [card(80, X), card(81, 4), card(82, X)];
    data.players_hands[2].playertables = tableRows({ 0: row });
    const game = await setupGame(data);

    await game.notif_cardsDiscarded({ args: { player_id: 2, card_ids: ["80", "81", "82"], row_idx: 0 } });

    expect(game.discardStock.topCard.id).toBe("81");
    expect(game.discardStock.getCardNumber()).toBe(3);
    expect(game._playerStats[2].table).toBe(0);
  });

  it("poolReplenished: adds the cards and updates the deck counter", async () => {
    const game = await gameWithStocks();

    await game.notif_poolReplenished({
      args: { cards: [card(40, 3), card(41, 11)], pool_groups: { 40: 40, 41: 41 }, deck_count: 30 },
    });

    expect(game.poolStock.ids()).toEqual([40, 41]);
    expect(game.deckStock.getCardNumber()).toBe(30);
  });

  it("shadowRefilled: new cards go to their slots and a revealed 13 joins a pool group", async () => {
    const players = { 1: { id: "1", name: "Me", player_no: "1" }, 2: { id: "2", name: "Lisa", player_no: "2" } };
    const game = await setupGame(gamedatas({ players, is_duel: true, pool: { 31: card(31, 5) } }));

    await game.notif_shadowRefilled({
      args: {
        shadow_cards: [card(60, 7), card(61, 7)],
        pool_cards: [card(62, 13, 31)],
        pool_groups: { 31: 31, 62: 31 },
        deck_count: 20,
      },
    });

    expect(game.shadowStocks[7].ids()).toEqual([60, 61]);
    expect(game.poolStock.ids()).toEqual([31, 62]);
    expect(game.poolStock.getCardElement({ id: 62 }).classList).toContain("lnk-pool-stacked");
    expect(game.poolStock.getCardElement({ id: 31 }).classList).not.toContain("lnk-pool-stacked");
    expect(game.deckStock.getCardNumber()).toBe(20);
  });

  it("shadowluxxed: the opponent takes a set from the Shadow Display", async () => {
    const players = { 1: { id: "1", name: "Me", player_no: "1" }, 2: { id: "2", name: "Lisa", player_no: "2" } };
    const shadow = [card(10, 3), card(11, 3), card(12, 8)];
    const game = await setupGame(gamedatas({ players, is_duel: true, shadow }));
    game._playerStats[2].hand = 6;

    await game.notif_shadowluxxed({ args: { player_id: 2, cards: [card(10, 3), card(11, 3)] } });

    expect(game.shadowStocks[3].ids()).toEqual([]);
    expect(game.shadowStocks[8].ids()).toEqual([12]);
    expect(game._playerStats[2].hand).toBe(8);
  });

  it("shadowluxxed: I take a set into my hand", async () => {
    const players = { 1: { id: "1", name: "Me", player_no: "1" }, 2: { id: "2", name: "Lisa", player_no: "2" } };
    const shadow = [card(10, 3), card(11, 3)];
    const game = await setupGame(gamedatas({ players, is_duel: true, shadow }));

    await game.notif_shadowluxxed({ args: { player_id: 1, cards: [card(10, 3), card(11, 3)] } });

    expect(game.handStock.ids()).toEqual([10, 11]);
    expect(game.shadowStocks[3].ids()).toEqual([]);
  });

  it("accepts notification args with or without the wrapper", () => {
    const game = createGame();

    expect(game._args({ args: { a: 1 } })).toEqual({ a: 1 });
    expect(game._args({ a: 1 })).toEqual({ a: 1 });
    expect(game._args(undefined)).toEqual({});
  });
});
