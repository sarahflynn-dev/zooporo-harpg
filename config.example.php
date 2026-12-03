<?php
// Copy this file to config.php and fill it in. config.php is git-ignored; never commit secrets.

// Discord "Connect" button. Create an application at https://discord.com/developers/applications,
// then under OAuth2 add this redirect: http://localhost:8000/account/discord/callback
// (and your live site's https://.../account/discord/callback when you deploy).
const DISCORD_CLIENT_ID = '';
const DISCORD_CLIENT_SECRET = '';

// Optional: set if the redirect URL can't be worked out from the request (e.g. behind a proxy).
const DISCORD_REDIRECT_URI = '';
