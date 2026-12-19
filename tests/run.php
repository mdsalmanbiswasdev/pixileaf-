<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/config/bootstrap.php';

$tests=[
 'INR formatting uses Indian digit grouping'=>money(12345678)==='₹1,23,456.78',
 'INR formatting preserves paise'=>money(9)==='₹0.09',
 'decimal prices parse to integer paise'=>price_to_paise('299.5')===29950,
 'whole rupee prices parse to integer paise'=>price_to_paise('120')===12000,
 'invalid negative prices are rejected'=>price_to_paise('-1')===null,
 'prices with excess precision are rejected'=>price_to_paise('1.234')===null,
 'percentage coupons use integer basis points'=>basis_point_discount(10001,2500)===2500,
 'large coupon arithmetic remains integer-safe'=>basis_point_discount(900000000000,3333)===299970000000,
 'HTML output is escaped'=>e('<script>')==='&lt;script&gt;',
];
$failed=0;
foreach($tests as $name=>$passed){fwrite($passed?STDOUT:STDERR,($passed?'PASS':'FAIL')." {$name}\n");if(!$passed)$failed++;}
fwrite($failed?STDERR:STDOUT,$failed?"{$failed} test(s) failed.\n":"All ".count($tests)." tests passed.\n");
exit($failed?1:0);
