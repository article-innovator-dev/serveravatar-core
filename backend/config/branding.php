<?php

return [

    /*
     * The panel's own branding, fixed here. A white label comes from Central, for servers connected to it
     * ({@see App\Services\Central\PanelBranding}); there is no setting for it on the server.
     *
     * The one place exempt from WhiteLabelTest, so the only place for the product's name.
     */
    'name' => 'ServerAvatar',

    'logo' => '/brand/serveravatar-horizontal-light.svg',

    'logo_dark' => '/brand/serveravatar-horizontal-dark.svg',

    'icon' => '/brand/serveravatar-mark-light.svg',

    'icon_dark' => '/brand/serveravatar-mark-dark.svg',

    'favicon' => '/brand/serveravatar-favicon.svg',

    'primary_color' => '#35B87A',

];
