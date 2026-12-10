<?php
declare(strict_types=1);
require __DIR__.'/../../api/solicitud-venta/_borrador-cancelacion.php';
function ck($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo 'PASS '.$msg.PHP_EOL;}
$folio='SV-2026-999999';$user='qa@example.invalid';
function row($i,$n,$state='BORRADOR',$owner='qa@example.invalid'){global $folio;return ['id'=>(string)$i,'eTag'=>'rev-'.$i,'fields'=>['Title'=>$n===1?$folio:$folio.'-02','Solicitud_Grupo'=>$folio,'Componente_Numero'=>$n,'Componente_Total'=>2,'Es_Principal'=>$n===1,'field_1'=>$state,'Vendedor_Correo'=>$owner,'field_8'=>'sin cambios']];}
$a=row(73,1);$b=row(74,2);
ck(array_column(svBorradorPlanCancelar([$b,$a],$folio,'73',$user),'id')===['73','74'],'grupo ordenado');
function reject($rows,$code,$id='73'){global $folio,$user;try{svBorradorPlanCancelar($rows,$folio,$id,$user);}catch(DomainException $e){ck($e->getMessage()===$code,$code);return;}throw new RuntimeException('No bloqueó '.$code);}
reject([$a,row(74,2,'BORRADOR','other@example.invalid')],'DRAFT_FORBIDDEN');
foreach(['APROBADA','PENDIENTE VOBO','PENDIENTE COBRANZA','PENDIENTE FIRMA','CORRECCION'] as $s)reject([$a,row(74,2,$s)],'DRAFT_NOT_EDITABLE');
reject([$a],'DRAFT_GROUP_INCOMPLETE');reject([$a,$b],'DRAFT_GROUP_INCOMPLETE','99');reject([$a,$b,$b],'DRAFT_GROUP_INCOMPLETE');
$p=svBorradorPlanCancelar([row(73,1,'CANCELADA'),$b],$folio,'73',$user);
$writes=[];
function svCurlJson($url,$method,$headers,$body=null){global $writes;$writes[]=[$method,$headers,json_decode($body,true)];return [];}
ck(svBorradorCancelarGrupo('fake',['siteId'=>'fixture','listId'=>'fixture'],$p)===2,'reintento parcial');
ck(count($writes)===1&&$writes[0][0]==='PATCH'&&$writes[0][2]===['field_1'=>'CANCELADA']&&in_array('If-Match: rev-74',$writes[0][1],true),'solo estado, con revision y sin DELETE');
