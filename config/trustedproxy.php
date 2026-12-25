<?php

return [

    /*
    | The addresses of the servers in front of the site (nginx, Cloudflare), separated by commas, or * when nothing else can
    | reach it. Without this the site takes all visitors for one address and writes http:// in its links.
    */
    'proxies' => env('TRUSTED_PROXIES'),

];
