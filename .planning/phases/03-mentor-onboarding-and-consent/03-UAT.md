---
status: complete
phase: 03-mentor-onboarding-and-consent
source: [03-01-SUMMARY.md, 03-02-SUMMARY.md, 03-03-SUMMARY.md, 03-04-SUMMARY.md, 03-05-SUMMARY.md, 03-06-SUMMARY.md, 03-07-SUMMARY.md, 03-08-SUMMARY.md, 03-09-SUMMARY.md, 03-10-SUMMARY.md, 03-11-SUMMARY.md, 03-12-SUMMARY.md]
started: 2026-10-20T12:49:43.593987+00:00
updated: 2026-10-20T16:11:05.431Z
---

## Current Test

[testing complete]

## Tests

### 1. Pokretanje aplikacije iz početka
expected: Zaustavi razvojni stack ako radi, pa pokreni composer dev uz aktivan PostgreSQL 18. Otvori http://127.0.0.1:8000/up i stranicu za prijavu. Aplikacija i Vite se pokreću bez grešaka, prijava se prikazuje i queue worker ostaje aktivan. Ne briši razvojnu bazu, podatke ni lock fajlove.
result: pass

### 2. Mentorski profil: raspored i čuvanje
expected: Prijavi se kao mentor i otvori profil. Profesionalni podaci, kategorije i privatni kontakti jasno su grupisani, telefon je opcion, a postoji jedno dugme Save profile. Delimičan unos može da se sačuva uz jasnu listu onoga što još nedostaje.
result: pass

### 3. Automatski pregled i kategorije
expected: Potvrđen mentor sa potpunim profilom i saglasnošću prelazi u Pending posle Save profile, bez posebnog Submit koraka. Izmene dok čeka pregled zadržavaju isti pregled. Administrator može da doda, preimenuje i deaktivira kategorije; sačuvane nedostupne kategorije jasno su označene.
result: pass

### 4. Odobrene izmene i nezavisna saglasnost
expected: Validne izmene odobrenog profila zadržavaju odobrenje; pokušaj uklanjanja obaveznih podataka prikazuje greške bez delimičnog čuvanja. Povlačenje saglasnosti radi nezavisno od neispravnog unosa, a ponovno davanje zahteva aktuelno stanje profila. Javna lista pripada fazi 4.
result: pass

### 5. Pregled i odluke administratora
expected: Administrator vidi aktuelni profil, može da odobri, odbije ili zatraži izmene uz obavezno objašnjenje. Mentor vidi odluku i objašnjenje u svom nalogu, a interni komentar ostaje privatan. Odbijen profil zahteva izričito ponovno otvaranje i ne postaje time odobren.
result: pass

### 6. Sakrivanje i zastareo pregled
expected: Administrator može da sakrije profil uz objašnjenje koje mentor vidi. Mentorovo čuvanje ili saglasnost ne poništavaju sakrivanje. Odluka iz zastarelog administratorskog prikaza traži ponovno učitavanje umesto prepisivanja novijih podataka.
result: pass

### 7. Pozivnica za novog mentora
expected: Administrator šalje pozivnicu na fiksnu adresu. Novi primalac otvara najnoviji link, bira svoju lozinku i prihvata uslove privatnosti. Može kasnije da dovrši profil; odobrenje dolazi tek kada ispuni potrebne uslove i sam da saglasnost.
result: pass

### 8. Pozivnica za postojećeg mentora
expected: Postojeći mentor prihvata pozivnicu posle normalne prijave odgovarajućim nalogom, uz očuvanu lozinku i istoriju. Pogrešno prijavljen nalog dobija jasan put da se odjavi i nastavi odgovarajućim nalogom. Ne nastaje dupli nalog niti promena postojeće uloge.
result: pass

### 9. Zamena i otkazivanje pozivnice
expected: Administrator može izričito da ponovo pošalje odnosno regeneriše ili otkaže neiskorišćenu pozivnicu. Stari link nakon zamene, kao i otkazan, istekao ili iskorišćen link, ne omogućava novo prihvatanje i prikazuje razumljivo objašnjenje.
result: pass

### 10. Administratorsko kreiranje i aktivacija
expected: Administrator kreira mentorski nalog bez biranja njegove upotrebljive lozinke. Mentor preko aktivacionog linka postavlja lozinku, prihvata privatnost, proverava podatke i izričito daje saglasnost. Samo kreiranje ili aktivacija ne daju saglasnost niti objavljuju profil.
result: pass

### 11. Status slanja mejlova
expected: U administratorskim i mentorskim prikazima status životnog ciklusa ostaje odvojen od queued/submitted/failed/cancelled statusa slanja. Submitted jasno znači prihvatanje od SMTP servera, ne dokaz prijema u inbox. Neuspeh slanja ne gubi sačuvani profil ili odluku.
result: pass

### 12. Čitljivost na telefonu, tabletu i desktopu
expected: Na širinama 390, 768 i 1280 px proveri dužu biografiju, duže kategorije, objašnjenja saglasnosti, odbijanja, sakrivanja i ponovnog učitavanja. Tekst i akcije su čitljivi, ništa bitno nije odsečeno i jasno je koji je sledeći korak.
result: pass

### 13. Tastatura i čitač ekrana
expected: Koristeći tastaturu i čitač ekrana izazovi greške u profilu, pozivnici, aktivaciji i administratorskim formama, uključujući ponovljenu Livewire validaciju. Sažetak i pojedinačne greške razumljivo se najavljuju, fokus stiže do odgovarajućeg polja i ispravka je jasna.
result: pass

### 14. Potvrda granica i dodatnih scenarija
expected: Potvrdi da prihvataš sledeće granice: nema dupliranja identiteta ili pretvaranja postojeće uloge, nema javnog izlaganja privatnih podataka i nema automatski izmišljene saglasnosti ili dokaza isporuke mejla. Za MENT-04/05/08/10 i MAIL-01/02 navedi dodatni očekivani scenario ako postoji, ili potvrdi da nema dodatnih scenarija.
result: pass

### 15. Normalized mentor registration creates exactly one private draft atomically
expected: Normalized mentor registration creates exactly one private draft atomically
result: pass
source: automated
coverage_id: 03-01-SUMMARY:D1

### 16. Valid partial owner saves preserve Unicode, defaults and private lifecycle with named missing fields
expected: Valid partial owner saves preserve Unicode, defaults and private lifecycle with named missing fields
result: pass
source: automated
coverage_id: 03-01-SUMMARY:D2

### 17. All three availability choices persist without altering approval or consent
expected: All three availability choices persist without altering approval or consent
result: pass
source: automated
coverage_id: 03-01-SUMMARY:D3

### 18. Complete verified consenting Save enters pending once and pending edits preserve the cycle
expected: Complete verified consenting Save enters pending once and pending edits preserve the cycle
result: pass
source: automated
coverage_id: 03-02-SUMMARY:D1

### 19. Active unique taxonomy selection, atomic invalid-ID rejection and unavailable saved choices
expected: Active unique taxonomy selection, atomic invalid-ID rejection and unavailable saved choices
result: pass
source: automated
coverage_id: 03-02-SUMMARY:D2

### 20. Fresh active administrators manage expertise, support and the existing shared domain catalog
expected: Fresh active administrators manage expertise, support and the existing shared domain catalog
result: pass
source: automated
coverage_id: 03-02-SUMMARY:D3

## Summary

total: 20
passed: 20
issues: 0
pending: 0
skipped: 0
blocked: 0

## Gaps

[none yet]

## Deferred Follow-Ups

- test: 4
  idea: "Clarify admin navigation, mentor workflows, statuses and next actions; user finds the admin UI unintuitive and unclear."
  deferred_at: 2026-10-20
  task: .planning/todos/pending/2026-10-20-clarify-admin-panel-navigation-and-workflows.md
  scheduled_in: "Phase 04, first planned work, per user decision"
  immediate_change: "Admin panel uses light mode only with the theme switcher hidden; loaded panel configuration and Pint verified."

## Human acceptance evidence

The user explicitly passed all 14 manual checkpoints, including screen-reader validation (13). At checkpoint 14 the user accepted the three stated safety boundaries and confirmed no additional scenarios for MENT-04/05/08/10 or MAIL-01/02. Six additional structured coverage entries are automated passes, not human observations. Local invitation fixtures intercepted outbound dispatch and do not establish external inbox delivery.
