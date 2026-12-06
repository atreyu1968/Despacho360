<?php
require __DIR__.'/../public/access.php';
function check_access(bool $condition,string $name):void{if(!$condition)throw new RuntimeException($name);}
$now=100000;
check_access(!access_expired($now-1800,$now-1800,$now),'exact inactivity boundary');
check_access(access_expired($now-1801,$now-1801,$now),'inactivity');
check_access(!access_expired($now-28800,$now-1,$now),'exact absolute boundary');
check_access(access_expired($now-28801,$now-1,$now),'absolute lifetime');
check_access(access_expired(0,0,$now),'missing timestamps');
check_access(access_expired($now-1,$now-2,$now),'invalid ordering');
check_access(access_expired($now-1,$now+1,$now),'future timestamp');
echo "OK: session expiry boundaries and invalid timestamps.\n";
