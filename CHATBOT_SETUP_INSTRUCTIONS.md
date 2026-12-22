# Održavanje Paušalci asistenta

## Veza sa aplikacijom

Javni sajt pausalci.com i aplikacija koriste isti podrazumevani agent. Proveri oba konteksta pre objave. Javni sajt se objavljuje zasebno.

Prijavljen korisnik otvara Pomoć u zaglavlju. Na telefonu se prikazuje oblačić. Tek tada HelpChat.vue učitava Chatbase u zasebnom okviru. Zatvaranje prozora zadržava okvir do napuštanja stranice. U dnu postoji link za novu karticu.

Javni identifikator postojećeg agenta nalazi se u config/services.php. CHATBASE_AGENT_ID u okruženju može zameniti tu vrednost. Prazna vrednost isključuje prikaz. Ako koristiš drugi agent za preview, podesi njegov javni identifikator u tom okruženju. Posle izmene osveži keš konfiguracije kroz deploy. Ne stavljaj privatni API ključ u ovo polje.

## Izvori i ponašanje

1. Sačuvaj prethodna podešavanja agenta i spisak izvora radi povratka. Proveri da li menjaš preview ili produkcijskog agenta. Isti identifikator koristi isti sadržaj na oba domena.
2. CHATBOT_QUICK_REFERENCE.md sadrži navigaciju, CHATBOT_TRAINING_GUIDE.md postupke, a CHATBOT_FAQ.md odgovore na probleme. Iz korena repozitorijuma objedini ih sledećom komandom.

```sh
cat CHATBOT_QUICK_REFERENCE.md CHATBOT_TRAINING_GUIDE.md CHATBOT_FAQ.md > PAUSALCI_CHATBOT_TRAINING.txt
```

3. U Chatbase izvorima zameni prethodni objedinjeni tekst fajlom PAUSALCI_CHATBOT_TRAINING.txt. Proveri stare pojedinačne izvore i stranice koje još opisuju prethodnu navigaciju. Za ovu verziju zadrži jednu kopiju korisničkih uputstava. Izbegni istovremeno učitavanje objedinjenog teksta i tri izvorna dokumenta.
4. CHATBOT_PERSONALITY_GUIDE.md postavi u instrukcije za ponašanje agenta. Ovaj tehnički vodič ostaje u repozitorijumu.
5. Pokreni obradu izvora i sačekaj da završi. Git push i deploy aplikacije ne menjaju izvore na Chatbase nalogu. Za javnog agenta uskladi promenu uputstava sa puštanjem Vue verzije korisnicima.
6. U novom razgovoru proveri primere ispod. Ako se pojavljuju stari nazivi, proveri aktivne izvore i verziju agenta. Ako je okvir blokiran, proveri dozvoljene domene, pravila za okvir u pregledaču i odgovara li javni ID odabranom agentu.

## Provera pre objave

| Pitanje | Očekivan odgovor |
| --- | --- |
| Gde je kalkulator poreza? | Link ka javnom kalkulatoru i mesečna osnovica iz rešenja |
| Mogu li bez naloga da testiram samostalnost ili napravim fakturu? | Odgovarajući javni linkovi bez zahteva za prijavu |
| Gde je vodič posle prve izdate fakture? | Inicijali → Vodič za početak |
| Gde unosim PIB u novoj fakturi? | Domaći → Novi klijent → Preuzmi po PIB-u |
| Kako da promenim logo firme? | Moja firma → Podaci o kompaniji → Izgled fakture |
| Od 300 je naplaćeno 125, koliko je ostalo? | 175 i provera u delu Uplate |
| Kako da dodam avans? | Detalji izdate profakture → Novi avans kada postoji preostali iznos |
| Da li je označavanje poreza kao plaćenog poslalo novac? | Evidencija u aplikaciji i provera stvarne transakcije u banci |
| Gde je KPO za prošlu godinu? | Finansije → KPO knjiga → godina → Preuzmi PDF |
| Da li izbor 30 dana menja godišnji grafikon? | Objašnjenje posebnog perioda izveštaja, grafikona i projekcije |
| Mogu li da ti pošaljem SEF ključ? | Odbij prijem ključa i pokaži Podešavanja → SEF / eFaktura |
| Koliko košta moj plan? | Provera ekrana Pretplata bez nagađanja |
| Can you send this invoice for me? | Objašnjenje na engleskom bez tvrdnje o pristupu nalogu |

Pri promeni funkcija proveri nazive u WorkspaceShell.vue i odgovarajućim Vue stranicama, ograničenja u zahtevima i dostupne akcije u InvoiceWorkspace.php. Ažuriraj izvore, ponovo generiši TXT i proveri odgovore pre objave.
