<?php
return ['default'=>env('CACHE_STORE','database'),'stores'=>['database'=>['driver'=>'database','connection'=>env('DB_CACHE_CONNECTION'),'table'=>'cache','lock_connection'=>env('DB_CACHE_LOCK_CONNECTION'),'lock_table'=>'cache_locks'],'array'=>['driver'=>'array','serialize'=>false]],'prefix'=>env('CACHE_PREFIX','jisshi_cache_')];
