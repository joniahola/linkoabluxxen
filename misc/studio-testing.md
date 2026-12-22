# Studio-testauslista

Testilista BGA Studioon: variantit (Base/Advanced/Expert), nostopakan laskuri, poistopakka ja kaksinpelivariantti The Duel.

## Valmistelut
- Testaa aina **uudella pöydällä**. Uusi variantti-optio ja kaksinpelin alkujako eivät näy vanhoissa pöydissä.
- Käytä tunnuksia dev0–dev4. Pelaajaa vaihdetaan nimen vieressä olevalla punaisella nuolella, tai URL:n `&testuser=`-parametrilla.
- Tallenna tila **Save**-paikkaan ennen jokaista hankalaa tilannetta (shadowluxx, pelin loppu). Silloin samaa kohtaa voi kokeilla uudelleen **Restore**lla.
- Pakan tai poolin tyhjentäminen nopeasti onnistuu phpMyAdminissa ("Go to game database"), esimerkiksi:
  `UPDATE card SET card_location='discardpile' WHERE card_location='deck' LIMIT 50;`
  Lataa sen jälkeen sivu uudelleen.
- Pidä toisen pelaajan välilehti auki rinnalla, jotta näet, päivittyvätkö muutokset ilman sivun latausta.

## 1. Perusasiat (3 pelaajaa, Base)
- [ ] Jokaisella on 13 korttia, poolissa on 6 korttia ja pakan laskuri näyttää **64** (4 pelaajalla 51, 5 pelaajalla 38).
- [ ] Keskirivillä on järjestyksessä poistopakka, nostopakka (kortin selkäpuoli ja laskuri) ja pooli. Poistopakka on aluksi tyhjä.
- [ ] Kapealla näytöllä rivi rivittyy siististi.

## 2. Nosto, kun abluxxaus ei onnistu (Base)
- [ ] Pelaa niin, ettei kukaan menetä kortteja. Peli siirtyy tilaan, jossa tekstinä on "couldn't abluxx" ja painikkeina **Draw from deck** ja **End turn without drawing**.
- [ ] Poolin kortin klikkaus nostaa sen. Pooli täydentyy kuuteen, ja vuoro vaihtuu.
- [ ] Nostopakan klikkaus nostaa pakasta, ja laskuri pienenee **molemmissa välilehdissä** ilman sivun latausta.
- [ ] Painikkeesta "End turn without drawing" lokiin tulee viesti ja vuoro vaihtuu.
- [ ] Kun pakka on tyhjä, "Draw from deck" -painike ei näy. Poolista voi silti nostaa.

## 3. Abluxxaus ja poistopakka
- [ ] **Take:** ryöstetty pelaaja nostaa yhtä monta korttia kuin häneltä vietiin. Laskuri päivittyy jokaisella nostolla, ja pooli täydentyy vasta viimeisen noston jälkeen.
- [ ] **Skip ja Discard:** poistopakassa näkyy vain päällimmäinen kortti. Jos rivissä oli jokeri, päällimmäisenä näkyy numerokortti.
- [ ] Sivun latauksen jälkeen poistopakan päällimmäinen kortti on sama kuin ennen latausta.
- [ ] Jos abluxxattavia pelaajia on useita, ne käsitellään myötäpäivään.
- [ ] Pelkkiä jokereita ei voi abluxxata.

## 4. Variantit
- [ ] **Advanced:** kun abluxxaus ei onnistu, vuoro vaihtuu suoraan eikä nostovaihetta tule.
- [ ] **Expert:** ykköset vievät saman määrän 13:ia ja pelkkiä jokereita. Yhdistelmä 1 + jokeri lasketaan ykkösiksi.
- [ ] **Expert:** ykköset voi edelleen abluxxata millä tahansa suuremmalla arvolla.
- [ ] Valittu variantti näkyy pöydän tiedoissa.

## 5. Pelin loppu ja pisteet
- [ ] Kun pelaaja pelaa viimeiset korttinsa, peli päättyy heti eikä abluxxausta tapahdu.
- [ ] Kun pakka on tyhjä ja poolin viimeinen kortti otetaan, peli päättyy heti, myös kesken ryöstetyn pelaajan nostojen.
- [ ] Pisteet lasketaan oikein: pöydällä oleva kortti +1, kädessä oleva kortti −1.
- [ ] Tasapelissä voittaa se, jolla on vähemmän kortteja kädessä, ja tie breaker -kuvaus näkyy tulossivulla.
- [ ] Tilastoissa näkyvät uudet rivit (nostot epäonnistuneen abluxxauksen jälkeen, varjorivistä napatut sarjat), eikä missään ole tyhjiä arvoja.
- [ ] Pelin uusinta (replay) toimii loppuun asti.

## 6. Piilotieto
- [ ] Kirjoita toisen pelaajan välilehdellä selaimen konsoliin `gameui.gamedatas.players_hands`. Siinä näkyy vain `hand_count`, ei kortteja.
- [ ] Katsojanäkymässä (`&testuser=` jollekulle, joka ei pelaa) käsi on piilossa, ja pöytä toimii.

## 7. The Duel (2 pelaajaa)

### Alkujako
- [ ] Kummallakin on 13 korttia, joista 2 on jokereita.
- [ ] Varjorivissä on 13 korttia, ei yhtään 13:a tai jokeria, ja saman arvon kortit ovat pinossa päällekkäin.
- [ ] Jos varjoriviin paljastui 13:ia tai jokereita, ne ovat poolissa alimman yksittäisen kortin päällä limittäin.
- [ ] Pakan laskuri on 109 − 26 − poolin korttien määrä − 13.

### Poolin ryhmät
- [ ] Ryhmän nosto (myös ryhmän lisäkortista klikkaamalla) vie koko ryhmän käteen, ja käsikorttien määrä kasvaa ryhmän koolla.
- [ ] Kun ryöstetty pelaaja nostaa ryhmän, se lasketaan yhdeksi nostoksi.
- [ ] Ryhmästä käteen siirtyneet kortit asettuvat käteen normaalisti eivätkä jää limittäin.

### Shadowluxxaus
- [ ] **Yksi vaihtoehto:** kortit menevät automaattisesti käteen, lokiin tulee viesti ja varjorivi täydentyy takaisin 13:een.
- [ ] Shadowluxxauksen jälkeen nostovaihetta ei tule, vaikka vastustajalta ei voisi abluxxata.
- [ ] **Useampi vaihtoehto:** peli siirtyy valintatilaan. Painikkeet näyttävät esimerkiksi "Take 2×5", ja vaihtoehdot korostuvat varjorivissä. Valinnan jälkeen vertailu jatkuu vastustajaan.
- [ ] **Määrä ei täsmää** (kolme 5:tä varjorivissä, pelaat kaksi 7:ää): mitään ei viedä varjorivistä.
- [ ] Järjestys on oikea: ensin varjorivi, sitten vastustaja.
- [ ] Jos varjorivin täydennyksessä paljastuu 13 tai jokeri, se siirtyy pooliin ryhmäksi, lokiin tulee viesti ja tilalle paljastetaan uusi kortti.
- [ ] Sivun lataus kesken pelin: varjorivi, poolin ryhmät, poistopakka ja laskuri näyttävät samalta kuin ennen latausta.

## 8. Zombie ja pelistä poistuminen
- [ ] Pelaaja poistuu pelistä nostovaiheessa (epäonnistunut abluxxaus): vuoro jatkuu nostamatta.
- [ ] Pelaaja poistuu pelistä varjorivin valintatilassa: ensimmäinen vaihtoehto valitaan automaattisesti, ja peli jatkuu.
- [ ] `debug_playAutomatically()` vie pelin loppuun sekä kaksin- että kolminpelissä ilman virheitä.

## 9. Käännökset
- [ ] Vaihda kieleksi suomi ja saksa ja tarkista uudet tekstit: tilakuvaukset, painikkeet, lokiviestit sekä "Draw deck", "Discard pile" ja "Shadow Display".

Lopuksi kannattaa vilkaista "BGA unexpected exceptions logs" -lokia pelialueen alla, ettei sinne ole tullut virheitä.
