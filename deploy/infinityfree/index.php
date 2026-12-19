<?php

/*
 | Front controller untuk hosting yang akar domainnya adalah folder ini (InfinityFree).
 | Semua permintaan diteruskan ke public/index.php; .htaccess menjaga agar .env, vendor, dan storage tidak bisa diunduh.
 */
require __DIR__.'/public/index.php';
