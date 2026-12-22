/**
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * LinkoAbluxxen implementation : © Joni Ahola aholanjoni@gmail.com
 */

define([
  "dojo",
  "dojo/_base/declare",
  "ebg/core/gamegui",
  "ebg/counter",
  getLibUrl("bga-animations", "1.x"),
  getLibUrl("bga-cards", "1.0.7"),
], function (dojo, declare, gamegui, counter, BgaAnimations, BgaCards) {
  return declare("bgagame.linko", ebg.core.gamegui, {
    constructor: function () {
      this.tableStocks = [];      // current player's per-row stocks
      this.othersStocks = {};     // { playerId: { tables[] } }
      this._playerStats = {};     // { playerId: { hand: N, table: N } }
      this.shadowStocks = {};     // The Duel: { value: LineStock } for values 1–12
      this._poolGroups = {};      // pool card id => group id (own id for single cards)
    },

    setup: function (gamedatas) {
      this._managerSetup(gamedatas);
      this._generatePlayAreasSetup(gamedatas);
      this._poolSetup(gamedatas);
      this._shadowSetup(gamedatas);
      this._discardSetup(gamedatas);
      this._currentPlayerSetup(gamedatas);
      this._otherPlayersSetup(gamedatas);
      this._playerBoardsSetup(gamedatas);
      this.setupNotifications();

      if (this.isSpectator) {
        document.getElementById("myhand_wrap")?.style.setProperty("display", "none");
      }
    },

    // -------------------------------------------------------------------------
    // Setup helpers
    // -------------------------------------------------------------------------

    _managerSetup: function (gamedatas) {
      this.animationManager = new BgaAnimations.Manager({
        animationsActive: () => this.bgaAnimationsActive(),
      });
      this.cardsManager = new BgaCards.Manager({
        animationManager: this.animationManager,
        type: "lnk-card",
        getId: (card) => card.id,
        // Real cards always have a type; the draw deck's fake cards don't and show their back
        isCardVisible: (card) => !!card.type,
        cardWidth: 128,
        cardHeight: 199,
        setupFrontDiv: (card, div) => {
          if (!card.type) return;
          div.dataset.type = card.type;
          this.addTooltipHtml(
            div.id,
            _(this.gamedatas.card_types[card.type_arg]?.card_name ?? card.type_arg)
          );
        },
      });
    },

    _makeTableRows: function (prefix) {
      // Rows rendered highest→lowest so newest (highest index) appears on top visually
      return Array.from({ length: 109 }, (_, i) => 108 - i)
        .map((i) => `<div id="${prefix}_row_${i}"></div>`)
        .join("");
    },

    _generatePlayAreasSetup: function (gamedatas) {
      const currentId = parseInt(gamedatas.current_player?.id ?? 0);
      // Sort by player_no so tables match the game-start turn order (player 1 first)
      const reordered = Object.values(gamedatas.players).sort(
        (a, b) => parseInt(a.player_no) - parseInt(b.player_no)
      );

      const playerSections = reordered
        .map((player) => {
          const pid    = parseInt(player.id);
          const isMe   = pid === currentId;
          const prefix = isMe ? "mytable" : pid + "_table";
          const badge  = `<span id="${pid}_hand_count_badge" class="lnk-hand-count-badge"></span>`;
          const label  = isMe ? _("You") : player.name;
          const activeAvatar = `<img src="https://static.studio.boardgamearena.com/data/themereleases/260507-0859/img/layout/active_player_nonack.gif" alt="" class="avatar avatar_active lnk-active-avatar" id="avatar_active_${pid}" style="display:none">`;
          return `
            <div id="cplayer_${pid}" class="lnk-combined-player${isMe ? " lnk-combined-player--me" : ""}">
              <div class="lnk-combined-player-label"><b>${label}</b>${badge}${activeAvatar}</div>
              <div id="${prefix}">${this._makeTableRows(prefix)}</div>
            </div>
          `;
        })
        .join("");

      document.getElementById("game_play_area").insertAdjacentHTML(
        "beforeend",
        `
        <div id="combined_table_area" class="whiteblock lnk-combined-table-area">
          <div id="combined_table_inner" class="lnk-combined-table-inner">
            ${playerSections}
          </div>
        </div>
        <div id="myhand_wrap" class="whiteblock lnk-hand-area">
          <b>${_("My hand")}</b>
          <div id="myhand"></div>
        </div>
        ${gamedatas.is_duel ? `
        <div id="shadow_area" class="whiteblock lnk-shadow-area">
          <b class="lnk-stock-label">${_("Shadow Display")}</b>
          <div id="shadow" class="lnk-shadow">
            ${Array.from({ length: 12 }, (_, i) => `<div id="shadow_val_${i + 1}" class="lnk-shadow-slot"></div>`).join("")}
          </div>
        </div>` : ""}
        <div id="pool_area" class="whiteblock lnk-center-area">
          <div class="lnk-card-stock-wrap">
            <b class="lnk-stock-label">${_("Discard pile")}</b>
            <div id="discard"></div>
          </div>
          <div class="lnk-card-stock-wrap">
            <b class="lnk-stock-label">${_("Draw deck")}</b>
            <div id="drawdeck"></div>
          </div>
          <div class="lnk-card-stock-wrap lnk-pool-wrap">
            <b class="lnk-stock-label">${_("Pool")}</b>
            <div id="pool" class="lnk-pool-cards"></div>
          </div>
        </div>
        `
      );

      dojo.addClass("game_play_area", "lnk-play-area");
    },

    _poolSetup: function (gamedatas) {
      this.deckStock = new BgaCards.Deck(
        this.cardsManager,
        document.getElementById("drawdeck"),
        {
          cardNumber: parseInt(gamedatas.deck_count ?? 0),
          autoUpdateCardNumber: false,
          counter: { position: "center", extraClasses: "round", counterId: "drawdeck_counter" },
        }
      );
      this.addTooltip("drawdeck", _("cards in deck"), "");
      // Clicking the deck draws from it whenever the current state allows drawing
      document.getElementById("drawdeck").addEventListener("click", () => {
        if (this._isDrawState() && this.deckStock.getCardNumber() > 0) {
          this.bgaPerformAction("actDrawCard", { cardId: 0 });
        }
      });

      this.poolStock = new BgaCards.LineStock(
        this.cardsManager,
        document.getElementById("pool"),
        { fanShaped: false, sort: (a, b) => a.type - b.type }
      );
      this.poolStock.setSelectionMode("none");

      const poolCards = gamedatas.pool ? Object.values(gamedatas.pool) : [];
      poolCards.forEach((c) => {
        this._poolGroups[c.id] = parseInt(c.location_arg) || parseInt(c.id);
      });
      if (poolCards.length > 0) {
        this.poolStock.addCards(poolCards).then(() => this._applyPoolGroups());
      }
    },

    _shadowSetup: function (gamedatas) {
      if (!gamedatas.is_duel) return;
      for (let v = 1; v <= 12; v++) {
        this.shadowStocks[v] = new BgaCards.LineStock(
          this.cardsManager,
          document.getElementById("shadow_val_" + v),
          { fanShaped: false, sort: false }
        );
      }
      this._addShadowCards(gamedatas.shadow ?? []);
    },

    _addShadowCards: async function (cards) {
      for (const card of cards) {
        await this.shadowStocks[parseInt(card.type)]?.addCard(card);
      }
    },

    /**
     * Pool groups (The Duel): a group is shown as overlapping cards, the base card
     * first. Order is set with CSS so it doesn't depend on the stock's insert order.
     */
    _applyPoolGroups: function () {
      const cards = this.poolStock.getCards();
      const typeById = {};
      cards.forEach((c) => (typeById[c.id] = parseInt(c.type)));

      cards.forEach((card) => {
        const id      = parseInt(card.id);
        const groupId = this._poolGroups[id] ?? id;
        const el      = this.poolStock.getCardElement(card);
        if (!el) return;
        const baseType = typeById[groupId] ?? parseInt(card.type);
        el.style.order = String(baseType * 1000 + groupId * 2 + (groupId === id ? 0 : 1));
        el.classList.toggle("lnk-pool-stacked", groupId !== id);
      });
    },

    _setPoolGroups: function (poolGroups) {
      if (!poolGroups) return;
      this._poolGroups = {};
      Object.entries(poolGroups).forEach(([id, groupId]) => {
        this._poolGroups[parseInt(id)] = parseInt(groupId);
      });
    },

    _discardSetup: function (gamedatas) {
      // Shows only the most recently discarded card
      this.discardStock = new BgaCards.Deck(
        this.cardsManager,
        document.getElementById("discard"),
        {
          cardNumber: parseInt(gamedatas.discard_count ?? 0),
          topCard: gamedatas.discard_top ?? undefined,
          autoUpdateCardNumber: true,
        }
      );
    },

    _setDeckCount: function (deckCount) {
      if (deckCount == null || !this.deckStock) return;
      this.deckStock.setCardNumber(parseInt(deckCount), null);
    },

    _isDrawState: function () {
      const state = this.gamedatas.gamestate?.name;
      return this.isCurrentPlayerActive() && (state === "RobbedPlayerDraw" || state === "NoAbluxxDraw");
    },

    _enablePoolDraw: function () {
      this.poolStock.setSelectionMode("single");
      this.poolStock.onSelectionChange = (selection) => {
        if (selection.length === 1) {
          this._onPoolCardSelectedForDraw(selection[0]);
        }
      };
      document.getElementById("pool_area")?.classList.add("lnk-hand-active");
    },

    _disablePoolDraw: function () {
      this.poolStock?.setSelectionMode("none");
      if (this.poolStock) this.poolStock.onSelectionChange = null;
      this.poolStock?.unselectAll();
      document.getElementById("pool_area")?.classList.remove("lnk-hand-active");
    },

    _currentPlayerSetup: function (gamedatas) {
      if (this.isSpectator) {
        this.handStock = null;
        this.tableStocks = [];
        return;
      }

      this.handStock = new BgaCards.LineStock(
        this.cardsManager,
        document.getElementById("myhand"),
        { fanShaped: false, sort: (a, b) => a.type - b.type }
      );
      this.handStock.setSelectionMode("none");

      // Create per-row stocks for current player
      this.tableStocks = [];
      for (let i = 0; i < 109; i++) {
        this.tableStocks.push(
          new BgaCards.LineStock(
            this.cardsManager,
            document.getElementById("mytable_row_" + i),
            { fanShaped: false, sort: false }
          )
        );
      }

      // Populate hand
      const hand = gamedatas.current_player?.hand
        ? Object.values(gamedatas.current_player.hand)
        : [];
      if (hand.length > 0) this.handStock.addCards(hand);

      // Populate table rows
      const playertables = gamedatas.current_player?.playertables || [];
      playertables.forEach((rowCards, i) => {
        if (rowCards && rowCards.length > 0) {
          this.tableStocks[i].addCards(rowCards);
        }
      });

      this._compactTableRows(document.getElementById("mytable"));
    },

    _otherPlayersSetup: function (gamedatas) {
      const currentId = parseInt(gamedatas.current_player?.id ?? 0);
      this.othersStocks = {};

      Object.keys(gamedatas.players_hands).forEach((id) => {
        if (parseInt(id) === currentId) return;

        const player = gamedatas.players_hands[id];

        // Per-row table stocks only — no hand stock (hands are hidden)
        const tables = [];
        for (let i = 0; i < 109; i++) {
          tables.push(
            new BgaCards.LineStock(
              this.cardsManager,
              document.getElementById(id + "_table_row_" + i),
              { fanShaped: false, sort: false }
            )
          );
        }

        this.othersStocks[id] = { tables };

        // Populate table rows
        const playertables = player.playertables || [];
        playertables.forEach((rowCards, i) => {
          if (rowCards && rowCards.length > 0) {
            tables[i].addCards(rowCards);
          }
        });

        this._compactTableRows(document.getElementById(id + "_table"));
      });
    },

    _playerBoardsSetup: function (gamedatas) {
      const currentId = parseInt(gamedatas.current_player?.id ?? 0);

      Object.values(gamedatas.players).forEach((player) => {
        const pid = parseInt(player.id);
        const playerData = gamedatas.players_hands[pid] ?? {};

        // Count initial hand cards
        const handCount = parseInt(playerData.hand_count ?? 0);

        // Count initial stacked cards across all rows
        let tableCount = 0;
        (playerData.playertables || []).forEach((row) => {
          tableCount += row?.length ?? 0;
        });

        this._playerStats[pid] = { hand: handCount, table: tableCount };

        // Add hand counter to player panel
        this.getPlayerPanelElement(player.id).insertAdjacentHTML(
          "beforeend",
          `<div><span id="hand-count-${pid}"></span> ${_("cards in hand")}</div>`
        );
        const ctr = new ebg.counter();
        ctr.create(`hand-count-${pid}`);
        ctr.setValue(handCount);
        this[`_handCtr_${pid}`] = ctr;

        // Set initial live score
        this._updateScore(pid);

        this._updateHandBadge(pid);
      });
    },

    _updateScore: function (playerId) {
      const stats = this._playerStats[playerId];
      if (!stats) return;

      const score = stats.table - stats.hand;
      const scoreCounter = this.bga?.playerPanels?.getScoreCounter(playerId);
      if (scoreCounter) {
        scoreCounter.setValue(score);
      }

      const ctr = this[`_handCtr_${playerId}`];
      if (ctr) ctr.setValue(stats.hand);

      this._updateHandBadge(playerId);
    },

    _updateHandBadge: function (playerId) {
      const stats = this._playerStats[playerId];
      const badge = document.getElementById(playerId + "_hand_count_badge");
      if (badge && stats) {
        badge.textContent = `(${stats.hand} ${_("cards in hand")})`;
      }
    },

    // -------------------------------------------------------------------------
    // Stock lookup helpers
    // -------------------------------------------------------------------------

    _getTableEl: function (playerId) {
      const currentId = parseInt(this.gamedatas.current_player?.id ?? 0);
      return parseInt(playerId) === currentId
        ? document.getElementById("mytable")
        : document.getElementById(playerId + "_table");
    },

    _compactTableRows: function (tableEl) {
      if (!tableEl) return;
      const rows = Array.from(tableEl.children);

      // z-index: higher row index = more on top (most recent play stays visible)
      rows.forEach((row) => {
        row.style.zIndex = parseInt(row.id.split("_").pop());
      });
    },

    _setActivePlayerIndicator: function (activePlayerId) {
      document.querySelectorAll(".lnk-active-avatar").forEach((el) => {
        var player_id = parseInt(el.id.replace("avatar_active_", ""));
        if(player_id === activePlayerId) {
          el.style.display = "";
          el.closest('.lnk-combined-player-label')?.classList.add('lnk-active-label');
        } else {
          el.style.display = player_id === activePlayerId ? "" : "none";
          el.closest('.lnk-combined-player-label')?.classList.remove('lnk-active-label');
        }
      });
    },

    _cleanRowEl: function (pid, rowIdx) {
      const currentId = parseInt(this.gamedatas.current_player?.id ?? 0);
      const prefix    = pid === currentId ? "mytable" : pid + "_table";
      const rowEl     = document.getElementById(prefix + "_row_" + rowIdx);
      if (rowEl) rowEl.querySelectorAll(".bga-cards_card").forEach((el) => el.remove());
    },

    _refreshAll: function () {
      document.querySelectorAll(".lnk-snatch-highlight").forEach((el) =>
        el?.classList.remove("lnk-snatch-highlight")
      );
      // Re-compact every player's table
      this._compactTableRows(document.getElementById("mytable"));
      Object.keys(this.othersStocks).forEach((id) => {
        this._compactTableRows(document.getElementById(id + "_table"));
      });
      // Refresh scores, hand counters, and badges for every player
      Object.keys(this._playerStats).forEach((pid) => {
        this._updateScore(parseInt(pid));
      });
    },

    _getTableStock: function (playerId, rowIdx) {
      const currentId = parseInt(this.gamedatas.current_player?.id ?? 0);
      if (playerId === currentId) {
        return this.tableStocks[rowIdx] ?? null;
      }
      return this.othersStocks[playerId]?.tables[rowIdx] ?? null;
    },

    _getHandStock: function (playerId) {
      const currentId = parseInt(this.gamedatas.current_player?.id ?? 0);
      if (playerId === currentId) return this.handStock;
      return null; // other players' hands are not shown
    },

    // -------------------------------------------------------------------------
    // Game & client states
    // -------------------------------------------------------------------------

    onEnteringState: function (stateName, args) {
      const activeId = parseInt(args?.active_player ?? 0);
      if (activeId) this._setActivePlayerIndicator(activeId);

      switch (stateName) {
        case "PlayerTurn":
          if (this.isCurrentPlayerActive()) {
            this.handStock.setSelectionMode("multiple");
            this.handStock.onSelectionChange = (selection) =>
              this._onHandSelectionChange(selection);
            document.getElementById("myhand_wrap")?.classList.add("lnk-hand-active");
          }
          break;
        case "RobbedPlayerDraw":
        case "NoAbluxxDraw":
          this.handStock?.setSelectionMode("none");
          if (this.isCurrentPlayerActive()) this._enablePoolDraw();
          break;
      }
    },

    onLeavingState: function (stateName) {
      switch (stateName) {
        case "PlayerTurn":
          this.handStock?.setSelectionMode("none");
          this.handStock?.unselectAll();
          if (this.handStock) this.handStock.onSelectionChange = null;
          document.getElementById("myhand_wrap")?.classList.remove("lnk-hand-active");
          break;
        case "ActivePlayerSnatch":
          this._refreshAll();
          break;
        case "RobbedPlayerDraw":
        case "NoAbluxxDraw":
          this._disablePoolDraw();
          break;
        case "ShadowluxxChoice":
          document.querySelectorAll(".lnk-shadow-slot.lnk-snatch-highlight").forEach((el) =>
            el.classList.remove("lnk-snatch-highlight")
          );
          break;
      }
    },

    // -------------------------------------------------------------------------
    // Action buttons
    // -------------------------------------------------------------------------

    _cardLabel: function (type) {
      return type == "14" ? "X" : type;
    },

    _onHandSelectionChange: function (selection) {
      this.statusBar.removeActionButtons();
      if (selection.length === 0) return;

      const nonJokers = selection.filter((c) => parseInt(c.type) !== 14);
      const types     = [...new Set(nonJokers.map((c) => String(c.type)))];

      if (types.length > 1) {
        this.statusBar.addActionButton(
          _("All cards must be the same number — Clear selection"),
          () => this.handStock.unselectAll()
        );
        return;
      }

      // Build label: e.g. "3×5 + 2×X" or "2×X"
      const jokerCount = selection.length - nonJokers.length;
      const numType    = types[0];
      const numCount   = nonJokers.length;
      const rep        = (n, lbl) => (n > 1 ? `${n}×${lbl}` : lbl);

      let summary;
      if (numType) {
        summary = rep(numCount, this._cardLabel(numType));
        if (jokerCount > 0) summary += ` + ${rep(jokerCount, "X")}`;
      } else {
        summary = rep(jokerCount, "X");
      }

      this.statusBar.addActionButton(`${_("Play")} ${summary}`, () => {
        this.bgaPerformAction("actPlayCard", {
          selectedCards: JSON.stringify(selection),
        }).then(() => this.handStock.unselectAll());
      });
      this.statusBar.addActionButton(_("Clear"), () => this.handStock.unselectAll());
    },

    onUpdateActionButtons: function (stateName, args) {
      if (!this.isCurrentPlayerActive()) return;

      switch (stateName) {
        case "PlayerTurn":
          // Buttons are driven by hand card selection — see _onHandSelectionChange
          this.statusBar.removeActionButtons();
          break;

        case "ActivePlayerSnatch": {
          const snatch     = args.snatch;
          const robbedName = args.robbed_name ?? "?";
          this.statusBar.removeActionButtons();
          this.statusBar.addActionButton(
            `${_("Take")} (${snatch.card_count} ${_("card(s) from")} ${robbedName})`,
            () => this.bgaPerformAction("actTakeSnatch", {})
          );
          this.statusBar.addActionButton(_("Skip"), () => {
            if (snatch.player_id) {
              const rowEl = document.getElementById(
                snatch.player_id + "_table_row_" + snatch.row_idx
              );
              if (rowEl) rowEl?.classList.remove("lnk-snatch-highlight");
            }
            this.bgaPerformAction("actSkipSnatch", {});
          });

          // Highlight the snatchable row
          if (snatch.player_id) {
            const rowEl = document.getElementById(
              snatch.player_id + "_table_row_" + snatch.row_idx
            );
            if (rowEl) rowEl?.classList.add("lnk-snatch-highlight");
          }
          break;
        }

        case "RobbedPlayerDecision": {
          const rowIdx  = args.snatch?.row_idx;
          const snatchIds = new Set((args.snatch?.card_ids ?? []).map(String));
          let cardSummary = "";
          if (rowIdx !== undefined && snatchIds.size > 0) {
            const cards = (this.tableStocks[rowIdx]?.getCards() ?? [])
              .filter((c) => snatchIds.has(String(c.id)));
            if (cards.length > 0) {
              cardSummary = " (" + cards.map((c) => this._cardLabel(c.type)).join(", ") + ")";
            }
          }
          this.statusBar.removeActionButtons();
          this.statusBar.addActionButton(_("Pick up") + cardSummary, () =>
            this.bgaPerformAction("actPickUp", {})
          );
          this.statusBar.addActionButton(_("Discard and draw") + cardSummary, () =>
            this.bgaPerformAction("actDiscard", {})
          );
          break;
        }

        case "RobbedPlayerDraw": {
          const drawCount = args.draw_count ?? 0;
          const deckCount = args.deck_count ?? 0;
          this.statusBar.removeActionButtons();

          if (deckCount > 0 && drawCount > 0) {
            this.statusBar.addActionButton(
              `${_("Draw from deck")} (${drawCount} ${_("remaining")})`,
              () => this.bgaPerformAction("actDrawCard", { cardId: 0 })
            );
          }
          // Pool cards are always clickable via the selection handler in onEnteringState
          break;
        }

        case "ShadowluxxChoice": {
          this.statusBar.removeActionButtons();
          (args.options ?? []).forEach((option) => {
            const count = option.card_ids.length;
            const label = count > 1 ? `${count}×${option.value}` : String(option.value);
            this.statusBar.addActionButton(`${_("Take")} ${label}`, () =>
              this.bgaPerformAction("actShadowluxx", { value: option.value })
            );
            document.getElementById("shadow_val_" + option.value)?.classList.add("lnk-snatch-highlight");
          });
          break;
        }

        case "NoAbluxxDraw": {
          this.statusBar.removeActionButtons();
          if ((args.deck_count ?? 0) > 0) {
            this.statusBar.addActionButton(_("Draw from deck"), () =>
              this.bgaPerformAction("actDrawCard", { cardId: 0 })
            );
          }
          this.statusBar.addActionButton(
            _("End turn without drawing"),
            () => this.bgaPerformAction("actSkipDraw", {}),
            { color: "secondary" }
          );
          break;
        }
      }
    },

    _onPoolCardSelectedForDraw: function (card) {
      this.bgaPerformAction("actDrawCard", { cardId: card.id }).then(() => {
        this.poolStock.unselectAll();
      });
    },

    // -------------------------------------------------------------------------
    // Notifications
    // -------------------------------------------------------------------------

    setupNotifications: function () {
      this.bgaSetupPromiseNotifications();
    },

    /** BGA can pass either the full notif object or just args directly. */
    _args: function (notif) {
      return notif?.args ?? notif ?? {};
    },

    /** Cards played from hand to player's table row */
    notif_cardPlayed: async function (notif) {
      const { player_id, cards, row_idx } = this._args(notif);
      if (player_id == null) return;
      const pid        = parseInt(player_id);
      const tableStock = this._getTableStock(pid, row_idx);

      if (this._playerStats[pid]) {
        this._playerStats[pid].hand -= cards.length;
        this._playerStats[pid].table += cards.length;
      }

      if (tableStock) await tableStock.addCards(cards);
      this._refreshAll();
    },

    /** Active player takes snatched cards into their hand */
    notif_snatchTaken: async function (notif) {
      const { player_id, robbed_id, cards, row_idx } = this._args(notif);
      if (player_id == null) return;
      const takerId    = parseInt(player_id);
      const robbedId   = parseInt(robbed_id);
      const tableStock = this._getTableStock(robbedId, row_idx);
      const handStock  = this._getHandStock(takerId);

      if (this._playerStats[takerId]) this._playerStats[takerId].hand += cards.length;
      if (this._playerStats[robbedId]) this._playerStats[robbedId].table -= cards.length;

      if (tableStock) {
        if (handStock) {
          await handStock.addCards(cards);
        } else {
          tableStock.removeCards(cards);
        }
      }
      const rowEl = document.getElementById(
        (robbedId === parseInt(this.gamedatas.current_player?.id ?? 0) ? "mytable" : robbedId + "_table") + "_row_" + row_idx
      );
      if (rowEl) rowEl?.classList.remove("lnk-snatch-highlight");
      this._cleanRowEl(robbedId, row_idx);
      this._refreshAll();
    },

    /** Active player declines — just clear the highlight */
    notif_snatchDeclined: async function (notif) {
      const { robbed_id, row_idx } = this._args(notif);
      if (robbed_id == null) return;
      const rowEl = document.getElementById(robbed_id + "_table_row_" + row_idx);
      if (rowEl) rowEl?.classList.remove("lnk-snatch-highlight");
      this._refreshAll();
    },

    /** Robbed player picks up their own cards back to hand */
    notif_cardsReturnedToHand: async function (notif) {
      const { player_id, card_ids, row_idx } = this._args(notif);
      if (player_id == null) return;
      const pid        = parseInt(player_id);
      const tableStock = this._getTableStock(pid, row_idx);
      const handStock  = this._getHandStock(pid);

      if (tableStock) {
        const cards = tableStock.getCards();
        if (cards.length > 0) {
          if (this._playerStats[pid]) {
            this._playerStats[pid].table -= cards.length;
            this._playerStats[pid].hand += cards.length;
          }
          if (handStock) {
            await handStock.addCards(cards);
          } else {
            tableStock.removeCards(cards);
          }
        }
      }
      this._cleanRowEl(pid, row_idx);
      this._refreshAll();
    },

    /** Robbed player discards their snatched cards */
    notif_cardsDiscarded: async function (notif) {
      const { player_id, card_ids, row_idx } = this._args(notif);
      if (player_id == null) return;
      const pid        = parseInt(player_id);
      const tableStock = this._getTableStock(pid, row_idx);

      if (tableStock) {
        // Same order as the server: jokers first, so the top card matches top_card
        const cards = tableStock
          .getCards()
          .sort((a, b) => (parseInt(b.type) === 14) - (parseInt(a.type) === 14));
        if (cards.length > 0) {
          if (this._playerStats[pid]) this._playerStats[pid].table -= cards.length;
          for (const card of cards) {
            await this.discardStock.addCard(card);
          }
        }
      }
      this._cleanRowEl(pid, row_idx);
      this._refreshAll();
    },

    /** Player draws a card (public — from pool, or face-down from deck for others) */
    notif_cardDrawn: async function (notif) {
      const { player_id, from_pool, cards, deck_count } = this._args(notif);
      if (player_id == null) return;
      this._setDeckCount(deck_count);
      const pid       = parseInt(player_id);
      const handStock = this._getHandStock(pid);
      const currentId = parseInt(this.gamedatas.current_player?.id ?? 0);

      if (from_pool && cards?.length) {
        if (this._playerStats[pid]) this._playerStats[pid].hand += cards.length;
        cards.forEach((c) => {
          delete this._poolGroups[parseInt(c.id)];
          // Clear the pool group layout before the card moves to the hand
          const el = this.poolStock.getCardElement(c);
          if (el) {
            el.style.order = "";
            el.classList.remove("lnk-pool-stacked");
          }
        });
        if (handStock) {
          await handStock.addCards(cards);
        } else {
          await this.poolStock.removeCards(cards);
        }
      } else if (!from_pool && pid !== currentId) {
        if (this._playerStats[pid]) this._playerStats[pid].hand += 1;
      }
      this._refreshAll();
    },

    /** Private notification for the player who drew from deck — reveals their card */
    notif_cardDrawnPrivate: async function (notif) {
      const { card } = this._args(notif);
      if (card && !this.isSpectator) {
        const pid = parseInt(this.gamedatas.current_player?.id ?? 0);
        if (this._playerStats[pid]) this._playerStats[pid].hand += 1;
        await this.handStock?.addCard(card);
      }
      this._refreshAll();
    },

    /** New cards added to pool from deck */
    notif_poolReplenished: async function (notif) {
      const { cards, deck_count, pool_groups } = this._args(notif);
      this._setDeckCount(deck_count);
      this._setPoolGroups(pool_groups);
      if (cards && cards.length > 0) {
        await this.poolStock.addCards(cards);
      }
      this._applyPoolGroups();
      this._refreshAll();
    },

    /** The Duel: Shadow Display refilled; revealed 13s and jokers went to the pool */
    notif_shadowRefilled: async function (notif) {
      const { shadow_cards, pool_cards, pool_groups, deck_count } = this._args(notif);
      this._setDeckCount(deck_count);
      this._setPoolGroups(pool_groups);
      await this._addShadowCards(shadow_cards ?? []);
      if (pool_cards?.length) {
        await this.poolStock.addCards(pool_cards);
      }
      this._applyPoolGroups();
    },

    /** The Duel: active player takes a set of cards from the Shadow Display */
    notif_shadowluxxed: async function (notif) {
      const { player_id, cards } = this._args(notif);
      if (player_id == null || !cards?.length) return;
      const pid       = parseInt(player_id);
      const handStock = this._getHandStock(pid);
      if (this._playerStats[pid]) this._playerStats[pid].hand += cards.length;

      if (handStock) {
        await handStock.addCards(cards);
      } else {
        await this.shadowStocks[parseInt(cards[0].type)]?.removeCards(cards);
      }
      this._refreshAll();
    },

    /** Player chose not to draw after failing to abluxx — log message only */
    notif_drawSkipped: async function (notif) {},

    /** Final scores (BGA framework updates scoreboard automatically) */
    notif_finalScore: async function (notif) {},
  });
});
