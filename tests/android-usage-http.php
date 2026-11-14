<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/store-admin-auth.php';
if (!isLocalEnvironment()) throw new RuntimeException('Local only');
session_name('aquellas_lunas_admin');session_id(bin2hex(random_bytes(16)));session_start();
$_SESSION[STORE_ADMIN_SESSION_KEY]=true;storeAdminCsrfToken();$id=session_id();session_write_close();
try {
    $c=curl_init('http://127.0.0.1/astro/admin/android/usage-policy.php');
    curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIE=>'aquellas_lunas_admin='.$id]);
    $body=curl_exec($c);
    if (curl_getinfo($c,CURLINFO_HTTP_CODE)!==200 || substr_count($body,'data-usage-row')!==49 || substr_count($body,'<fieldset>')!==3 || substr_count($body,'class="presentation-category usage-group"')!==16) throw new RuntimeException('Admin GET failed');
    curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'action=publish']);curl_exec($c);
    if (curl_getinfo($c,CURLINFO_HTTP_CODE)!==403) throw new RuntimeException('CSRF failed');
    echo "PASS authenticated admin 200, 49 rules, three filter groups, invalid CSRF 403; no publications\n";
}finally {session_id($id);session_start();$_SESSION=[];session_destroy();}
