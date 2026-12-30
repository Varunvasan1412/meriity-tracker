<?php

// Exit code 0 when this PHP can run Meriity Teams.
foreach (['curl', 'fileinfo', 'mbstring', 'openssl', 'pdo_sqlite', 'tokenizer', 'ctype', 'dom'] as $e) {
    if (! extension_loaded($e)) {
        exit(1);
    }
}
exit(PHP_VERSION_ID >= 80300 ? 0 : 1);
