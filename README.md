# Trello → Discord relay

Post een Discord-bericht als er iets gebeurt op een Trello-board: kaart aangemaakt, verplaatst, afgerond, gearchiveerd of er komt een reactie. Een kleine PHP-server op een VPS zonder sudo, bereikbaar via een vaste ngrok-URL.

```
Trello → ngrok → php -S :8080 → trello-webhook.php → Discord
```

## Bestanden

- `trello-webhook.php` ontvangt de events van Trello en post naar Discord
- `register-webhook.php` registreert de webhook bij Trello (verwijdert eerst de oude)
- `env.php` leest de `.env`
- `.env.example` laat zien welke variabelen er zijn

## Instellen

Kopieer `.env.example` naar `.env` en vul het in. `TRELLO_API_SECRET` staat op dezelfde pagina als je API-key (https://trello.com/power-ups/admin). Met de secret controleert de relay of een verzoek echt van Trello komt.

Zet `.env` bij voorkeur één map **boven** de relay-map: `php -S` serveert anders ook `.env`, en `.htaccess` doet daar niets.

## Draaien

```bash
pm2 start "php -S 0.0.0.0:8080" --name php-relay --cwd ~/trello-php-relay
pm2 start "./ngrok http --url=https://jouw-domein.ngrok-free.dev 8080" --name tunnel
pm2 save
```

Voor opstarten na een reboot zonder sudo, in `crontab -e`:

```
@reboot /usr/bin/pm2 resurrect
```

## Webhook registreren

```bash
php register-webhook.php
```

Dit gebruikt `TRELLO_CALLBACK_URL` uit `.env`. Een andere URL meegeven kan ook: `php register-webhook.php https://.../trello-webhook.php`.

Controleren: de webhook moet `active: true` zijn.

```bash
curl "https://api.trello.com/1/tokens/$TRELLO_TOKEN/webhooks?key=$TRELLO_API_KEY"
```

## Als het niet werkt

| Probleem | Oplossing |
|---|---|
| Geen berichten | `pm2 status`: draaien `php-relay` en `tunnel`? Is de webhook actief? |
| 404 | Relay gestart zonder `--cwd`; opnieuw starten |
| `ERR_NGROK_8012` | Relay draait niet of op een andere poort dan ngrok |
| `ERR_NGROK_4018` | `./ngrok config add-authtoken <token>` |
| 401 in de ngrok-log | `TRELLO_API_SECRET` of `TRELLO_CALLBACK_URL` klopt niet met wat je registreerde |
| Trello zet de webhook uit | Te veel mislukte calls; opnieuw registreren |
