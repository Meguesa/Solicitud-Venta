<?php
declare(strict_types=1);
// Laboratorio QA exclusivamente. No consulta ni escribe expedientes.
function svccDefs():array{
    return [
        'entre_calles'=>['captura','Entre calles','text',['entre_calles']],
        'beneficiario_1'=>['captura','Beneficiario 1 · nombre completo','text',['beneficiario_1']],
        'beneficiario_2'=>['captura','Beneficiario 2 · nombre completo','text',['beneficiario_2']],
        'deudor_nombre'=>['captura','Nombre del deudor solidario','text',['deudor_nombre','nombre_deudor_firma']],
        'deudor_parentesco'=>['captura','Parentesco del deudor','text',['deudor_parentesco']],
        'deudor_nacimiento'=>['captura','Nacimiento del deudor','date',['deudor_nacimiento']],
        'deudor_domicilio'=>['captura','Domicilio del deudor','text',['deudor_domicilio']],
        'fecha_servicio'=>['operacion','Fecha confirmada del servicio','date',['fecha_servicio']],
        'hora_servicio'=>['operacion','Hora confirmada del servicio','time',['hora_servicio']],
        'escritura'=>['corporativo','Número de escritura','text',['escritura']],
        'escritura_fecha'=>['corporativo','Fecha de escritura','date',['escritura_fecha']],
        'notario'=>['corporativo','Nombre del notario','text',['notario']],
        'notario_no'=>['corporativo','Número de notaría','text',['notario_no']],
        'ciudad_firma'=>['firma','Ciudad efectiva de firma','text',['ciudad_firma']],
        'estado_firma'=>['firma','Estado efectivo de firma','text',['estado_firma']],
        'fecha_firma'=>['firma','Fecha efectiva de firma','date',['dia_firma','mes_firma','ano_firma']],
        'cliente_no'=>['procap','Número de contratante confirmado en ProcaP','text',['cliente_no']],
    ];
}
function svccControles(string $tpl):array{
    $maps=svContratoMapas();if(!isset($maps[$tpl]))throw new DomainException('Formato inválido.');
    $fields=array_column($maps[$tpl]['campos'],1);$res=[];
    foreach(svccDefs() as $k=>$def){
        if($k==='cliente_no'&&!in_array($tpl,['LOTE','TOTAL_SERVICE'],true))continue;
        if(array_intersect($fields,$def[3]))$res[$k]=$def;
    }
    return $res;
}
function svccEjemplos():array{
    return ['entre_calles'=>'CALLE A Y CALLE B','beneficiario_1'=>'ANA QA','beneficiario_2'=>'LUIS QA',
        'deudor_nombre'=>'PEDRO QA','deudor_parentesco'=>'HERMANO','deudor_nacimiento'=>'1985-05-20','deudor_domicilio'=>'CALLE QA 100',
        'fecha_servicio'=>'2026-12-15','hora_servicio'=>'10:30','escritura'=>'12345','escritura_fecha'=>'2020-01-15',
        'notario'=>'NOTARIO QA','notario_no'=>'99','ciudad_firma'=>'MONTERREY','estado_firma'=>'NUEVO LEÓN',
        'fecha_firma'=>'2026-12-15','cliente_no'=>'QA-000001'];
}
function svccRender(string $tpl,array $input):array{
    $defs=svccControles($tpl);
    $v=['cliente_no'=>'QA-000001','solicitud_no'=>'SV-9999-000001','proveedor'=>'REPRESENTANTE QA',
        'proveedor_declaracion'=>'REPRESENTANTE QA','cliente_nombre'=>'ANA EJEMPLO QA','nombres'=>'ANA',
        'paterno'=>'EJEMPLO','materno'=>'QA','nac_dia'=>'10','nac_mes'=>'05','nac_ano'=>'1980','edad'=>'46',
        'nacionalidad'=>'MEXICANA','correo'=>'qa@example.invalid','telefono'=>'8100000000','rfc'=>'TEST800510AAA',
        'calle'=>'CALLE QA','numero'=>'100','colonia'=>'COLONIA QA','municipio'=>'MONTERREY','estado'=>'NUEVO LEÓN',
        'cp'=>'64000','descripcion'=>'SERVICIO FUNERARIO QA','sustituto'=>'SUSTITUTO QA','nombre_sustituto_firma'=>'SUSTITUTO QA',
        'finado'=>'FINADO QA','propiedad'=>'LOTE QA','manzana'=>'A','seccion'=>'ORO','lote'=>'10',
        'subtotal'=>'$100,000.00','iva'=>'$16,000.00','intereses'=>'$0.00','total'=>'$116,000.00',
        'letra'=>'CIENTO DIECISÉIS MIL PESOS 00/100 M.N.','nombre_proveedor_firma'=>'REPRESENTANTE QA','nombre_cliente_firma'=>'ANA EJEMPLO QA'];
    $errors=[];$clean=[];
    foreach($defs as $key=>$def){
        foreach($def[3] as $f)unset($v[$f]);
        $value=$input[$key]??'';
        if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||strlen($value)>360||preg_match('/[\x00-\x1f\x7f]/',$value)){
            $errors[$key]='Dato inválido.';$clean[$key]='';continue;
        }
        $value=trim($value);$clean[$key]=$value;
        if($value==='')continue;
        if($def[2]==='date'){
            if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||(int)$m[1]<1900||(int)$m[1]>2100){
                $errors[$key]='Fecha inválida.';continue;
            }
            if($key==='fecha_firma'){
                $v['dia_firma']=$m[3];$v['mes_firma']=$m[2];$v['ano_firma']=$m[1];continue;
            }
            $value=$m[3].'/'.$m[2].'/'.$m[1];
        }elseif($def[2]==='time'&&!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$value)){
            $errors[$key]='Hora inválida.';continue;
        }
        foreach($def[3] as $field)$v[$field]=$value;
    }
    $r=svContratoRenderMapa($tpl,$v,false,true);
    return ['valores'=>$v,'captura'=>$clean,'errores'=>$errors,'vista'=>$r['vista'],'pendientes'=>$r['pendientes']];
}
