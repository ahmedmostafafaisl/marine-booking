<?php

return [

    /*
    | Attachments on chat messages. Files are kept on the PRIVATE disk and handed out through short-lived signed links (so a link
    | works in an <img> / download without a token, and stops working after `url_minutes`; every list of messages brings fresh ones).
    */
    'attachments' => [
        'max_per_message' => 5,
        'max_kilobytes' => 10240,                                  // 10 MB each
        'images' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        'files' => ['pdf', 'doc', 'docx', 'xls', 'xlsx'],
        'url_minutes' => 120,
    ],

];
