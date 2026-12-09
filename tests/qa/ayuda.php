<?php
declare(strict_types=1);
require __DIR__.'/../../ayuda/catalogo.php';
function qa(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
qa(count(svAyudaEscenarios())===10,'Faltan escenarios');
foreach([['',[0,99]],['bytes=0-1',[0,1]],['bytes=40-',[40,99]],['bytes=-20',[80,99]],['bytes=95-200',[95,99]],['bytes=100-',null],['bytes=8-2',null],['bytes=0-1,4-8',null],['bytes=-0',null],['bytes=-',null]] as [$range,$expected])qa(svAyudaRange($range,100)===$expected,'Range: '.$range);
echo "PASS AYUDA: 10 temas y 10 rangos HTTP\n";
