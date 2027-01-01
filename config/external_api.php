<?php
return [
    'enabled'=>(bool)env('EXTERNAL_CATALOG_ENABLED',false),
    'client_ids'=>array_values(array_filter(array_map('trim',explode(',',(string)env('EXTERNAL_CATALOG_CLIENT_IDS',''))))),
];
