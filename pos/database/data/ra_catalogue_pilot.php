<?php
$seed = [];
foreach (['Mobile Phones','Tablets','iPads'] as $i=>$type) {
    $seed[] = ['type',null,$type,$i+1,null,null,null];
}
foreach ([['Mobile Phones','Apple',1],['Mobile Phones','Samsung',2],['Tablets','Samsung',2],['iPads','Apple',1]] as [$type,$brand,$rank]) {
    $seed[] = ['brand',$type,$brand,$rank,null,null,null];
}
$seed[] = ['series','Mobile Phones/Samsung','Galaxy S Series',1,null,null,null];
foreach ([
    ['Mobile Phones/Apple','iPhone 15','4/48/Apple_iPhone_15.jpg','IPHONE 15'],
    ['Mobile Phones/Samsung/Galaxy S Series','Galaxy S24 Ultra','b/be/Samsung-Galaxy-S24-Ultra-Front.jpg','TGspot.co.il'],
    ['Tablets/Samsung','Galaxy Tab S9','0/05/Samsung_Galaxy_Tab_S9.png','AnVuong1222004 (11); crop by Striker9498'],
    ['iPads/Apple','iPad Air 2','8/86/IPad_Air_2.jpg','AbdulSubhanRaza'],
] as [$parent,$name,$file,$author]) {
    $seed[] = ['model',$parent,$name,1,'https://upload.wikimedia.org/wikipedia/commons/'.$file,$author.' · CC BY-SA 4.0','https://commons.wikimedia.org/wiki/File:'.basename($file)];
}
return $seed;
