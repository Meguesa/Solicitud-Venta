<?php
declare(strict_types=1);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/autorizacion.php';
require_once rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/').'/api/solicitud-venta/consulta-aprobadas.php';
svSolicitudRequireAuthentication();
if(!svSolicitudEstaAutenticado()||!svConsultaAprobadasPermisos(svSolicitudUsuario())['sobreimpresion']){http_response_code(403);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit;}
$tipo=$_GET['tipo']??'';
// Copias de referencia exactas, verificadas por SHA-256.
$manifest=json_decode(<<<'FONDOS_JSON'
{
  "CH_PREVISION": [
    "01LSUODMZBKBT4KDUP7BBYXI2SDHS4FOS5",
    1746119,
    "36546cbab3d622fead893a85482ae4b1d88fc53d9972ecb8f9e89d9ba02ed6a7",
    [
      [
        426,
        628754,
        "8f7b495301af420e23061a9693b8b36b5015c7a438d5737774478e231b71166c"
      ],
      [
        632065,
        586066,
        "6cf274fad961990be0d0c8077836da54a75681de7e3e2a83c920e46b927cef12"
      ],
      [
        1218446,
        495852,
        "3815fa012366005f2ebb3a4baecdf801f6615ce5815976af73054dba074f6db2"
      ],
      [
        1714612,
        30988,
        "5e03e0a63adb46e36551df4e3880a3d9863efc85b8cde95fed8a05a860b46f86"
      ]
    ]
  ],
  "CH_UI": [
    "01LSUODM72SN7ULDT6SZF3W4CEGOBKV44I",
    1077373,
    "932c9cb688857d8c344b4157e9163741c9a45f6248ff7647a7f86573fdf2a067",
    [
      [
        412,
        523952,
        "ede222df40f97faa0d01921cebb4766eedf326f8c5afdf3c286e4bbcb55a6855"
      ],
      [
        527249,
        549725,
        "331ae034d3cd78abf0eaf6046a89e2a5c8a2bafcda87923cce8cab1b646da16c"
      ]
    ]
  ],
  "AF_PREVISION": [
    "01LSUODM6IRPN4J35VBJHLUEGWRBY3H54X",
    1432773,
    "848634a2e2288f388890291edf27c3bf4ceed874eff416e92d157f604e012de3",
    [
      [
        412,
        575741,
        "d04277c9471c355ca7f4e7baf422952a1223ed715b759fc5b4675370d9bfd01d"
      ],
      [
        579038,
        853336,
        "6c14dab4dcaeae530911d039b7e5738977842bfb52fab75401e78f7aadaff405"
      ]
    ]
  ],
  "AF_UI": [
    "01LSUODM6SQIKCDMHHQZHKD5V3RM3QT6LX",
    1107649,
    "2c8f940a4b56a849f4eb1744cc4bb6dd2e40a0a34517995e2ac0c278445ddc49",
    [
      [
        412,
        535646,
        "26d897eed7c666b6b4dd3d49424c505bfd8c87229ae6518ba8a989afd5b169a4"
      ],
      [
        538943,
        568307,
        "bf9f2930a89e8299cdf8c02fef0567b98dbbd719e67b9987f668f445bbaaa8ca"
      ]
    ]
  ],
  "LOTE": [
    "01LSUODMZTITHT5Q7IRRDYFTPRAYJGHPJB",
    1313411,
    "03ed8080ef0c46f0311ef92bd82f9acd69bcd6dbdb3346baa9a1165d3f07b0c5",
    [
      [
        412,
        617451,
        "2a13db3f71e6cf740f2db53c249df8a68a1165d361069d7057492c4b92c67951"
      ],
      [
        620748,
        692264,
        "4544e35ea7153fa92c6e6d8472845abacdd6441fa762071860ac1ab924a1f722"
      ]
    ]
  ],
  "TOTAL_SERVICE": [
    "01LSUODMYAJ2LXULB5KFGJHV4JDKSECMHT",
    1992490,
    "68c6b47e7dc42dbcd5223196be5961aa599d4329b08438cc8a56c294d003f942",
    [
      [
        426,
        687734,
        "9c0d7d206badf84f35520756f77c40efe07d25e16b0126d5b7d5de437209a5a2"
      ],
      [
        691045,
        639740,
        "16be4786d169af104f2e3555704d90e227588a55df12d5e7f2da327f80fbf0a9"
      ],
      [
        1331100,
        627265,
        "c4e62d343d4458f320c58f32fc739e8203a0995087a89d9af944fc6ad237f162"
      ],
      [
        1958679,
        33292,
        "b37203c575b34554d7181e6999b2ead171b2d94cd36395822b3d356948997683"
      ]
    ]
  ]
}
FONDOS_JSON
,true,512,JSON_THROW_ON_ERROR);
if(!is_string($tipo)||!isset($manifest[$tipo])){http_response_code(404);exit;}
[$id,$size,$hash,$pages]=$manifest[$tipo];
$page=filter_var($_GET['pagina']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>count($pages)]]);
if($page===false){http_response_code(404);exit;}
[$offset,$length,$imageHash]=$pages[$page-1];
try{
    $cfg=svConfig();
    if(strcasecmp($cfg['siteId'],'meguesajdjp.sharepoint.com,7d618515-ccdf-44ae-aec4-c446c915b022,deb28a80-f058-4343-87f1-e268cef2dc10')!==0)throw new RuntimeException('SITE');
    $token=svGraphToken($cfg['tenantId'],$cfg['clientId'],$cfg['clientSecret']);
    $bytes=svHistBytes($token,'b!FYVhfd_MrkSuxMRGyRWwIoCKst5Y8ENDh_HiaM7y3BDXY4RKYQLtRYANEO3r0ysO',$id,$size);
    if(strlen($bytes)!==$size||!hash_equals($hash,hash('sha256',$bytes))||!str_starts_with($bytes,'%PDF-'))throw new RuntimeException('HASH');
    // Los PDF normalizados contienen una única imagen JPEG de página completa.
    // El manifiesto se obtuvo de los archivos exactos verificados por SHA-256.
    if($offset<0||$length<4||$offset+$length>$size)throw new RuntimeException('RANGE');
    $jpeg=substr($bytes,$offset,$length);
    if(strlen($jpeg)!==$length||!str_starts_with($jpeg,"\xff\xd8\xff")||!str_ends_with($jpeg,"\xff\xd9")||!hash_equals($imageHash,hash('sha256',$jpeg)))throw new RuntimeException('IMAGE_HASH');
    header('Content-Type: image/jpeg');header('Content-Disposition: inline; filename="'.$tipo.'_P'.$page.'_REFERENCIA.jpg"');header('Content-Length: '.$length);echo $jpeg;
}catch(Throwable $e){http_response_code(502);echo 'Fondo no disponible o no verificado.';}
