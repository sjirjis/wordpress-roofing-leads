# WordPress roofing leads

A WordPress site whose quote form saves the lead, checks for duplicates, updates HubSpot and alerts the owner.

**[Try the live demo](https://stevenjirjisportfolio-d30rdy6d3p.live-website.com/roofing/)** (a two-minute narrated video is at the top of the page)

[![The demo's main screen](screenshots/desktop.png)](https://stevenjirjisportfolio-d30rdy6d3p.live-website.com/roofing/)

## The problem

Someone asked for a quote. Did anyone call them back?

## What it does

- Saves every quote request in WordPress before anything else happens
- Recognizes a returning customer and updates their record instead of adding a second one
- Sends the lead to HubSpot, and keeps a retry list if that fails
- Alerts the owner by text, and texts the customer only if they ticked the consent box
- Records what each person agreed to, and when

## What is real and what is simulated

The business is made up. Each visitor gets a private copy of the data, erased after about a day.

| Part | State |
|---|---|
| WordPress, custom theme, two custom plugins, quote form, duplicate check, retry list, consent log | Real |
| HubSpot | Simulated in the public demo. Adding, updating and deleting a contact were each checked once against a real HubSpot account |
| Text messages | Simulated: an on-screen phone. Nothing is sent |

## How it is built

- `wp-content/themes/larkspur-slate`: the theme
- `wp-content/plugins/lsr-leads`: the form, lead steps, HubSpot connection, consent log and nightly erase
- `wp-content/plugins/lsr-sitecare`: nightly cleanup and a site care page
- `start.mjs` and `blueprint.json`: a throwaway local WordPress, with no PHP or database to install

### Installing on WordPress

Install both plugins, then the theme, and activate them in that order. The pages are made automatically. Set permalinks to "Post name".

To connect HubSpot, set `LSR_HUBSPOT_KEY` in `wp-config.php` to a service key with `crm.objects.contacts.read` and `crm.objects.contacts.write`. In demo mode it accepts only example.com-style addresses, and it only changes contacts it created itself.

Have the texting consent wording reviewed before using it for a real business.

## Run it

Needs [Node.js](https://nodejs.org) 22 or newer.

```
npm install
npm start
```

Then open http://localhost:4320. The first start takes a minute or two.

## Test it

The browser tests use Microsoft Edge. Stop the running copy first.

```
npm test
```

## More

[See my other demos](https://stevenjirjisportfolio-d30rdy6d3p.live-website.com/) or [find me on Upwork](https://www.upwork.com/freelancers/~01fefd062f114e8558).
