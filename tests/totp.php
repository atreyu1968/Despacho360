<?php
require __DIR__.'/../public/security.php';
// Public RFC 6238 test vector at timestamp 59, using six decimal digits.
$sample=mfa_base32(str_repeat('1234567890',2));
if(mfa_decode($sample)!==str_repeat('1234567890',2))exit(1);
if(mfa_code($sample,1)!=='287082')exit(1);
if(mfa_match($sample,'287082',-1,59)!==1)exit(1);
if(mfa_match($sample,'287082',1,59)!==null)exit(1);
echo "OK: TOTP vector and replay protection\n";
