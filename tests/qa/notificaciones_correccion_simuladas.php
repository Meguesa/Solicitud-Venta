<?php
function svNotificarEntradaVoboComercial(...$args): array {return ['enviado'=>false,'destinatarios'=>[],'grupo'=>'CORREO_SIMULADO'];}
function svNormalizarDestinatarios($a){return array_values(array_filter($a,fn($v)=>filter_var($v,FILTER_VALIDATE_EMAIL)));}
function svNotificacionesConfig(){return ['sender'=>'qa@example.invalid'];}
function svEnviarCorreoGraph(...$a){throw new RuntimeException('QA_EMAIL_DISABLED');}
function svEstadoResultadoEnvio($sent,$error){return $sent?'SIN_CONFIRMACION':'NO_ENVIADO';}
function svGuardarEvidenciaNotificacion($token,$site,$folio,$file,$data){$s=fixtureRead();$s['files'][$folio][$file]=base64_encode(json_encode($data));fixtureWrite($s);}
