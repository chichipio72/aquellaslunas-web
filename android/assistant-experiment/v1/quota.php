<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once dirname(__DIR__,3).'/includes/assistant/registry-http.php';
try {
    [$mobile,$repo,$installation,$ledger]=assistantRegistryHttp('GET');
    echo assistantJson(assistantRegistryQuotaResponse($repo,$installation,$mobile,$ledger));
} catch(Throwable $error){assistantRegistryHttpError($error);}
