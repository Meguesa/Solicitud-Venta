<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require_once __DIR__.'/_common.php';
require_once __DIR__.'/_borrador-cancelacion.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')svResponderError(405,'METHOD_NOT_ALLOWED','Metodo no permitido.');
if(($_SERVER['HTTP_X_SV_CONFIRMAR']??'')!=='borrar-borrador'||!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE']??'')),'application/json')||in_array(strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE']??'')),['cross-site','same-site'],true))svResponderError(403,'DRAFT_CONFIRMATION_REQUIRED','Confirma el borrado desde Mis solicitudes.');
$config=svConfig();
$user=svUsuarioAutenticado($config['tenantId'],$config['clientId']);
$correo=strtolower(trim((string)($user['preferred_username']??$user['upn']??'')));
if($correo==='')svResponderError(403,'USER_EMAIL_REQUIRED','No se identifico al vendedor.');
$p=json_decode((string)file_get_contents('php://input'),true);
$folio=strtoupper(trim((string)($p['folio']??'')));$id=trim((string)($p['itemId']??''));$rev=trim((string)($p['revision']??''));
if(!is_array($p)||($p['confirmar']??false)!==true||!preg_match('/^SV-\d{4}-\d{6,}$/D',$folio)||!preg_match('/^[1-9]\d*$/D',$id)||$rev===''||strlen($rev)>180||str_contains($rev,"\r")||str_contains($rev,"\n"))svResponderError(400,'INVALID_DRAFT','Selecciona y confirma un borrador vigente.');
try{
    $token=svGraphToken($config['tenantId'],$config['clientId'],$config['clientSecret']);
    $plan=svBorradorPlanCancelar(svBorradorLeerGrupoCancelar($token,$config,$folio),$folio,$id,$correo);
    if(!hash_equals($plan[0]['revision'],$rev))svResponderError(409,'DRAFT_CONFLICT','El borrador cambió. Actualiza la lista antes de confirmar nuevamente.');
    $cols=svCurlJson('https://graph.microsoft.com/v1.0/sites/'.rawurlencode($config['siteId']).'/lists/'.rawurlencode($config['listId']).'/columns?$select=name,choice,text','GET',['Authorization: Bearer '.$token,'Accept: application/json']);
    foreach(($cols['value']??[]) as $col)if(($col['name']??'')==='field_1'&&is_array($col['choice']??null)&&!in_array(SV_BORRADOR_CANCELADO,$col['choice']['choices']??[],true)&&empty($col['choice']['allowTextEntry']))svResponderError(409,'DRAFT_CANCEL_STATUS_UNAVAILABLE','El estado CANCELADA no está habilitado en SharePoint. Contacta a Sistemas; no se modificó el folio.');
    $n=svBorradorCancelarGrupo($token,$config,$plan);
    $final=svBorradorPlanCancelar(svBorradorLeerGrupoCancelar($token,$config,$folio),$folio,$id,$correo);
    foreach($final as $r)if($r['estado']!==SV_BORRADOR_CANCELADO)throw new RuntimeException('Cancelacion incompleta.');
    error_log('Solicitud Venta cancelacion '.$folio.' por propietario autenticado; componentes '.$n);
    echo json_encode(['ok'=>true,'folio'=>$folio,'estatus'=>SV_BORRADOR_CANCELADO,'componentes'=>$n,'message'=>'Borrador retirado de pendientes. Se conserva el folio y expediente.'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(DomainException $e){$code=$e->getMessage();svResponderError($code==='DRAFT_FORBIDDEN'?403:409,$code,'El grupo no es un borrador editable de tu cuenta. Actualiza Mis solicitudes.');}
catch(Throwable $e){error_log('Solicitud Venta cancelacion '.$folio.': '.$e->getMessage());svResponderError(409,'DRAFT_CANCEL_UNCONFIRMED','No se confirmó la cancelación completa. Actualiza Mis solicitudes y completa la cancelación si aparece pendiente. No se eliminaron archivos ni folios.');}
