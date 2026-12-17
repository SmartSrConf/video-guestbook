# Video Guestbook

App per iPad: agli eventi gli invitati lasciano un videomessaggio.

- `app/` contiene i file che vanno sul sito Aruba.
- Gli aggiornamenti si installano da `aggiorna.php` o dalla sezione **Service** dell'area organizzatore (stesso metodo di BurracoNoiSei): legge i file da questo repository con un token di sola lettura.
- `config.php` (token e password) NON è nel repository: resta solo sul sito. Si crea copiando `config.example.php`.
- Gli eventi sono salvati sul sito in `data/eventi.json` tramite `eventi.php` (la cartella `data/` non viene mai toccata dagli aggiornamenti).
- I video registrati restano sull'iPad (memoria di Safari): gli aggiornamenti non li toccano.
- Area organizzatore: 5 tocchi rapidi nell'angolo in alto a sinistra, poi PIN (iniziale 1234).
