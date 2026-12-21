<?php

return [

    /*
     * Central's own address, fixed: whoever answers there decides this panel's name and logo and delivers
     * its addons. Used only while the panel is connected to Central
     * ({@see App\Services\Central\CentralAddress}); until then it is never contacted.
     */
    'url' => 'https://api.serveravatar.ai',

    /*
     * Another Central for our own test systems, and only on this domain. Any other address counts as no
     * Central at all. install.sh writes CENTRAL_URL when Central installs the server.
     */
    'domain' => 'serveravatar.ai',
    'override' => rtrim((string) env('CENTRAL_URL', ''), '/'),

];
