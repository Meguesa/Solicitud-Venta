<?php
declare(strict_types=1);
require dirname(__DIR__) . '/sv-pilot.php';
function check($ok, string $label): void { if (!$ok) throw new RuntimeException($label); }
$id='01800000-0000-4000-8000-000000000001';
$user='01800000-0000-4000-8000-000000000002';
$other='01800000-0000-4000-8000-000000000003';
$p=['schema'=>1,'id'=>$id,'tipoSolicitud'=>'SERVICIO','tipoOperacion'=>'USO INMEDIATO','lugar'=>'CHURUBUSCO','formaPago'=>'CONTADO'];
check(svqa_payload($p)===$p,'valid');
check(svqa_payload($p+['cliente'=>'test'])===null,'reject additional fields');
check(svqa_payload(array_replace($p,['lugar'=>'Other']))===null,'reject free text');
check(svqa_payload(array_replace($p,['id'=>'../outside']))===null,'reject invalid ID');
check(svqa_payload(array_replace($p,['schema'=>'1']))===null,'reject string version');
check(svqa_payload(array_replace($p,['tipoSolicitud'=>['SERVICIO']]))===null,'reject array');
$base=realpath(sys_get_temp_dir()).'/svqa-test-'.bin2hex(random_bytes(12));
check(mkdir($base,0700),'test private root');
try {
    $created=svqa_store($base,$user,$p,1000);
    check($created['status']===201 && $created['result']==='created','first receipt');
    check($created['receipt']===['id'=>$id,'receivedAt'=>1000],'receipt ID and timestamp');
    $repeated=svqa_store($base,$user,$p,2000);
    check($repeated['status']===200 && $repeated['result']==='duplicate','retry');
    check($repeated['receipt']===$created['receipt'],'same receipt');
    $changed=array_replace($p,['formaPago'=>'CREDITO']);
    check(svqa_store($base,$user,$changed,3000)['status']===409,'conflicting retry');
    $path=$base.'/sv-demo-receipts/'.hash('sha256',$user).'/'.$id.'.json';
    check((fileperms($path)&0777)===0600,'file permissions');
    check((fileperms(dirname($path))&0777)===0700,'directory permissions');
    check(count(glob(dirname($path).'/*.json'))===1,'one record only');
    check(json_decode(file_get_contents($path),true)===['payload'=>$p,'receivedAt'=>1000],'original unchanged');
    check(svqa_store($base,$other,$changed,4000)['status']===201,'per account scope');
    check(svqa_store($base.'/missing',$user,$p,5000)['status']===503,'fail closed if outside private base');
    $new=array_replace($p,['id'=>'01800000-0000-4000-8000-000000000004']);
    check(symlink($path,dirname($path).'/'.$new['id'].'.json'),'test symlink');
    check(svqa_store($base,$user,$new,5000)['status']===503,'refuse symlink');
} finally {
    $iter=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iter as $entry) {
        if($entry->isLink() || !$entry->isDir()) unlink($entry->getPathname());
        else rmdir($entry->getPathname());
    }
    rmdir($base);
}
echo "SV QA server: strict payload, private storage, idempotent receipts and conflicts passed.\n";
