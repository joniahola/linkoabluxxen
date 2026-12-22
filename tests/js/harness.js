/**
 * Loads linko.js outside BGA: the AMD define() call is captured and its factory is
 * run with small fakes of the BGA framework, dojo and the bga-cards library.
 * The fakes only implement what linko.js uses.
 */
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { vi } from "vitest";

const SOURCE = readFileSync(resolve(import.meta.dirname, "../../linko.js"), "utf8");

/** Minimal bga-cards stock: keeps cards in order and gives each one a DOM element. */
export class FakeStock {
  constructor(manager, element, settings = {}) {
    this.manager = manager;
    this.element = element;
    this.settings = settings;
    this.cards = [];
    this.elements = new Map();
    this.setSelectionMode = vi.fn();
    this.unselectAll = vi.fn();
    this.onSelectionChange = null;
  }

  async addCard(card) {
    const key = String(card.id);
    // Like bga-cards, adding a card moves it from the stock it was in
    FakeStock.all.forEach((stock) => stock !== this && stock._detach(card));
    let el = FakeStock.elementById.get(key);
    if (!el) {
      el = document.createElement("div");
      el.className = "bga-cards_card";
      el.dataset.cardId = key;
      FakeStock.elementById.set(key, el);
    }
    if (!this.cards.some((c) => String(c.id) === key)) this.cards.push(card);
    this.elements.set(key, el);
    this.element?.appendChild(el);
    return true;
  }

  async addCards(cards) {
    for (const card of cards) await this.addCard(card);
    return true;
  }

  async removeCards(cards) {
    cards.forEach((card) => {
      this.elements.get(String(card.id))?.remove();
      this._detach(card);
    });
    return true;
  }

  _detach(card) {
    const key = String(card.id);
    this.cards = this.cards.filter((c) => String(c.id) !== key);
    this.elements.delete(key);
  }

  getCards() {
    return [...this.cards];
  }

  getCardElement(card) {
    return this.elements.get(String(card.id));
  }

  ids() {
    return this.cards.map((c) => parseInt(c.id));
  }
}
FakeStock.all = new Set();
FakeStock.elementById = new Map();

/** Minimal bga-cards Deck: a card count and the cards added on top. */
export class FakeDeck extends FakeStock {
  constructor(manager, element, settings = {}) {
    super(manager, element, settings);
    this.cardNumber = settings.cardNumber ?? 0;
    this.topCard = settings.topCard;
  }

  async addCard(card) {
    await super.addCard(card);
    this.topCard = card;
    if (this.settings.autoUpdateCardNumber) this.cardNumber++;
    return true;
  }

  setCardNumber(cardNumber, topCard) {
    this.cardNumber = cardNumber;
    if (topCard !== null && topCard !== undefined) this.topCard = topCard;
    return Promise.resolve(true);
  }

  getCardNumber() {
    return this.cardNumber;
  }
}

/** BGA status bar: records the action buttons. */
export class FakeStatusBar {
  constructor() {
    this.buttons = [];
  }

  removeActionButtons() {
    this.buttons = [];
  }

  addActionButton(label, callback, options = {}) {
    this.buttons.push({ label, callback, options });
  }

  labels() {
    return this.buttons.map((b) => b.label);
  }

  click(label) {
    const button = this.buttons.find((b) => b.label === label);
    if (!button) throw new Error(`No button "${label}" in [${this.labels().join(", ")}]`);
    return button.callback();
  }
}

class FakeCounter {
  create(id) {
    this.id = id;
  }

  setValue(value) {
    this.value = value;
  }
}

function trackStock(Base) {
  return class extends Base {
    constructor(...args) {
      super(...args);
      FakeStock.all.add(this);
    }
  };
}

/** Runs linko.js and returns the game class prototype passed to dojo's declare(). */
function loadGamePrototype() {
  let factory;
  const define = (deps, fn) => {
    factory = fn;
  };
  const getLibUrl = (name, version) => `${name}/${version}`;
  const ebg = { core: { gamegui: function () {} }, counter: FakeCounter };
  const translate = (text) => text;
  new Function("define", "getLibUrl", "ebg", "_", SOURCE)(define, getLibUrl, ebg, translate);

  const dojo = { addClass: (id, cls) => document.getElementById(id)?.classList.add(cls) };
  const declare = (name, base, prototype) => prototype;
  const BgaAnimations = { Manager: class {} };
  const BgaCards = {
    Manager: class {
      constructor(settings) {
        this.settings = settings;
      }
    },
    LineStock: trackStock(FakeStock),
    Deck: trackStock(FakeDeck),
  };
  return factory(dojo, declare, ebg.core.gamegui, ebg.counter, BgaAnimations, BgaCards);
}

/**
 * Creates a game instance with the BGA framework methods linko.js calls replaced by
 * fakes. The current player is 1 unless overridden.
 */
export function createGame(overrides = {}) {
  FakeStock.all = new Set();
  FakeStock.elementById = new Map();
  document.body.innerHTML = '<div id="game_play_area"></div><div id="panels"></div>';

  const prototype = loadGamePrototype();
  const game = Object.create(prototype);
  prototype.constructor.call(game);

  const scoreCounters = {};
  Object.assign(game, {
    gamedatas: { current_player: { id: 1 }, gamestate: { name: "PlayerTurn" } },
    isSpectator: false,
    statusBar: new FakeStatusBar(),
    scoreCounters,
    bga: {
      playerPanels: {
        getScoreCounter: (id) => (scoreCounters[id] ??= new FakeCounter()),
      },
    },
    bgaPerformAction: vi.fn(() => Promise.resolve()),
    bgaSetupPromiseNotifications: vi.fn(),
    bgaAnimationsActive: () => false,
    isCurrentPlayerActive: vi.fn(() => true),
    addTooltip: vi.fn(),
    addTooltipHtml: vi.fn(),
    getPlayerPanelElement: (id) => {
      let panel = document.getElementById(`panel_${id}`);
      if (!panel) {
        panel = document.createElement("div");
        panel.id = `panel_${id}`;
        document.getElementById("panels").appendChild(panel);
      }
      return panel;
    },
  }, overrides);
  return game;
}

/** Card as the server sends it (string values, like the DB returns). */
export function card(id, type, locationArg = 0) {
  return { id: String(id), type: String(type), type_arg: String(type), location_arg: String(locationArg) };
}

/** Empty display rows (109) with the given rows filled. */
export function tableRows(filled = {}) {
  return Array.from({ length: 109 }, (_, i) => filled[i] ?? []);
}

/** gamedatas for setup(): players 1 (current), 2 and 3 unless overridden. */
export function gamedatas(overrides = {}) {
  const players = overrides.players ?? {
    1: { id: "1", name: "Me", player_no: "1", score: "0" },
    2: { id: "2", name: "Lisa", player_no: "2", score: "0" },
    3: { id: "3", name: "Louis", player_no: "3", score: "0" },
  };
  const playersHands = {};
  Object.keys(players).forEach((id) => {
    playersHands[id] = { name: players[id].name, hand_count: 13, playertables: tableRows() };
  });
  return {
    players,
    players_hands: playersHands,
    current_player: { id: 1, hand: {}, playertables: tableRows() },
    card_types: {},
    pool: {},
    discard_top: null,
    discard_count: 0,
    deck_count: 64,
    variant: 1,
    is_duel: false,
    shadow: [],
    gamestate: { name: "PlayerTurn" },
    ...overrides,
  };
}

/** Runs setup() and waits for the stocks' pending promises. */
export async function setupGame(data, overrides = {}) {
  const game = createGame(overrides);
  game.gamedatas = data;
  game.setup(data);
  await flush();
  return game;
}

export async function flush() {
  for (let i = 0; i < 5; i++) await Promise.resolve();
}
