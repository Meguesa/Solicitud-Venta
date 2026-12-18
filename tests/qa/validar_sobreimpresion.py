from pathlib import Path
import json, sys, subprocess
from pypdf import PdfReader
root=Path(sys.argv[1])
expected=json.loads((root/'expected.json').read_text())

# Calibración Apodaca, coordenadas exactas de los widgets del PDF autorizado.
AF_APODACA = [
    (1, 'cliente_no', [213.37, 848.052228, 302.775, 863.710228], 0, 0),
    (1, 'solicitud_no', [357.9, 847.452228, 441.286, 863.084228], 0, 0),
    (1, 'nombres', [64.491, 778.828228, 302.418, 794.109228], 0, 0),
    (1, 'paterno', [345.5, 778.228228, 440.917, 792.892228], 0, 0),
    (1, 'materno', [447.868, 777.633228, 578.413, 792.449228], 0, 0),
    (1, 'nac_dia', [113.583, 762.049228, 180.884, 774.555228], 1, 0),
    (1, 'nac_mes', [186.845, 761.832228, 231.064, 774.238228], 1, 0),
    (1, 'nac_ano', [239.031, 761.524228, 302.319, 774.012228], 1, 0),
    (1, 'edad', [335.375, 761.111228, 397.661, 773.595228], 1, 0),
    (1, 'calle', [56.124, 708.993228, 210.748, 725.946228], 0, 0),
    (1, 'numero', [233.748, 708.689228, 280.996, 725.177228], 0, 0),
    (1, 'entre_calles', [313.026, 707.398228, 579.048, 724.834228], 0, 0),
    (1, 'colonia', [63.065, 691.878228, 167.5, 706.578228], 0, 0),
    (1, 'municipio', [214.595, 691.387228, 280.898, 705.922228], 0, 0),
    (1, 'estado', [318.959, 690.831228, 409.349, 705.470228], 0, 0),
    (1, 'cp', [438.376, 690.523228, 480.599, 704.953228], 0, 0),
    (1, 'telefono', [506.614, 690.097228, 578.944, 704.658228], 0, 0),
    (1, 'descripcion', [39.608, 410.700165, 573.413, 434.369165], 0, 4096),
    (1, 'subtotal', [74.375, 338.40252, 174.76, 354.08952], 2, 0),
    (1, 'iva', [205.781, 337.81152, 311.184, 353.52152], 2, 0),
    (1, 'intereses', [356.245, 337.19952, 452.622, 352.86952], 2, 0),
    (1, 'total', [485.644, 336.67452, 573.999, 352.30952], 2, 0),
    (1, 'letra', [106.395, 320.40452, 573.9, 335.64652], 0, 0),
    (1, 'sustituto', [107.792, 201.019811, 573.213, 214.215811], 0, 0),
    (1, 'beneficiario_1', [115.756, 177.483228, 573.147, 190.644228], 0, 0),
    (1, 'beneficiario_2', [123.72, 165.285228, 573.081, 178.411228], 0, 0),
    (2, 'nombre_proveedor_firma', [35.136, 80.4282283, 284.068, 92.0562283], 1, 0),
    (2, 'nombre_cliente_firma', [328.179, 82.1822284, 578.113, 93.8152283], 1, 0),
    (2, 'dia_firma', [90.497, 43.2472284, 132.702, 55.6652283], 1, 0),
    (2, 'mes_firma', [137.664, 43.5292283, 182.88, 55.9652283], 1, 0),
    (2, 'ano_firma', [186.838, 43.8232284, 230.047, 56.2472284], 1, 0),
    (2, 'nombre_sustituto_firma', [330.357, 44.6822284, 574.268, 56.2792283], 1, 0),
]

# Rectángulos exactos Lote 3408 V4 y TS 3410 (rectángulos de clipping + matrices cm).
LOTE_CALIBRADO = [
    (1, 'cliente_no', [213.285, 850.356583, 302.697, 865.542583], 0, 0),
    (1, 'solicitud_no', [363.563291, 850.356583, 446.943291, 865.542583], 0, 0),
    (1, 'nombres', [70.1102913, 781.495583, 308.201291, 795.675583], 0, 0),
    (1, 'paterno', [351.359291, 781.495583, 446.810291, 795.675583], 0, 0),
    (1, 'materno', [453.815291, 781.495583, 584.415291, 795.675583], 0, 0),
    (1, 'nac_dia', [113.608, 764.274583, 180.944, 776.430583], 1, 0),
    (1, 'nac_mes', [186.938, 764.274583, 231.168, 776.430583], 1, 0),
    (1, 'nac_ano', [239.173, 764.274583, 302.487, 776.430583], 1, 0),
    (1, 'edad', [335.607, 764.274583, 397.912, 776.430583], 1, 0),
    (1, 'calle', [61.8512913, 711.588583, 216.618291, 727.801583], 0, 0),
    (1, 'numero', [239.683291, 711.588583, 286.943291, 727.801583], 0, 0),
    (1, 'entre_calles', [319.054291, 711.588583, 585.322291, 727.801583], 0, 0),
    (1, 'colonia', [68.8302913, 694.360583, 173.364291, 708.548583], 0, 0),
    (1, 'municipio', [220.548291, 694.360583, 286.896291, 708.548583], 0, 0),
    (1, 'estado', [325.042291, 694.360583, 415.499291, 708.548583], 0, 0),
    (1, 'cp', [444.608291, 694.360583, 486.833291, 708.548583], 0, 0),
    (1, 'telefono', [512.932291, 694.360583, 585.295291, 708.548583], 0, 0),
    (1, 'propiedad', [415.129646, 441.76352, 580.064646, 449.27552], 0, 0),
    (1, 'manzana', [144.327291, 402.780874, 238.899291, 414.966874], 0, 0),
    (1, 'seccion', [281.109291, 402.780874, 379.699291, 414.966874], 0, 0),
    (1, 'lote', [409.846291, 402.780874, 519.493291, 414.966874], 0, 0),
    (1, 'subtotal', [67.824, 262.790228, 167.479, 277.019228], 2, 0),
    (1, 'iva', [201.651, 262.790228, 303.312, 277.019228], 2, 0),
    (1, 'intereses', [351.577, 262.790228, 447.194, 277.019228], 2, 0),
    (1, 'total', [484.397, 262.790228, 579.001, 277.019228], 2, 0),
    (1, 'letra', [100.974, 244.493228, 577.967, 257.707228], 0, 0),
    (2, 'deudor_nombre', [32.095, 907.431, 163.985, 926.404], 0, 0),
    (2, 'deudor_parentesco', [170.949, 908.292, 303.84, 927.271], 0, 0),
    (2, 'deudor_nacimiento', [309.803, 909.153, 441.683, 928.126], 0, 0),
    (2, 'deudor_domicilio', [448.657, 910.014, 579.527, 928.981], 0, 0),
    (2, 'dia_firma', [236.298, 700.051228, 276.59, 715.418228], 1, 0),
    (2, 'mes_firma', [283.568, 700.344228, 327.882, 715.735228], 1, 0),
    (2, 'ano_firma', [333.855, 700.656228, 377.162, 716.041228], 1, 0),
    (2, 'nombre_proveedor_firma', [34.362, 656.476228, 284.811, 668.104228], 1, 0),
    (2, 'nombre_cliente_firma', [329.018, 658.302228, 576.445, 669.911228], 1, 0),
    (2, 'nombre_deudor_firma', [182.376, 600.904, 427.774, 612.498], 1, 0),
]
TOTAL_SERVICE_CALIBRADO = [
    (1, 'cliente_no', [226.26829134, 846.2512284, 305.76429134, 859.8532284], 0, 0),
    (1, 'solicitud_no', [353.333, 846.9492284, 441.877, 860.6002284], 0, 0),
    (1, 'proveedor', [157.451, 805.9612284, 299.26, 814.2112284], 0, 0),
    (1, 'cliente_nombre', [41.859, 796.2262284, 170.596, 804.4072284], 0, 0),
    (1, 'proveedor_declaracion', [93.445, 504.5292284, 247.272, 512.8382284], 0, 0),
    (1, 'escritura', [183.953, 495.8842284, 214.141, 503.5422284], 0, 0),
    (1, 'escritura_fecha', [255.325, 495.2462284, 327.73, 503.1272284], 0, 0),
    (1, 'notario', [431.233, 496.1722284, 545.854, 504.2742284], 0, 0),
    (1, 'notario_no', [102.569, 487.3482284, 140.799, 495.0492284], 0, 0),
    (1, 'nacionalidad', [185.859, 59.49858273, 250.194, 67.32958273], 0, 0),
    (1, 'correo', [150.734, 50.20058273, 271.333, 58.32758273], 0, 0),
    (1, 'telefono', [306.466, 48.18493706, 405.965, 56.20093706], 0, 0),
    (2, 'rfc', [291.87, 946.3022284, 396.497, 954.2112284], 0, 0),
    (2, 'calle', [217.41, 936.8042284, 491.993, 945.3582284], 0, 0),
    (2, 'numero', [529.16, 935.5862284, 545.288, 943.1592284], 0, 0),
    (2, 'colonia', [56.472, 924.24093706, 169.136, 932.17993706], 0, 0),
    (2, 'cp', [223.405, 922.82093706, 275.731, 930.53093706], 0, 0),
    (2, 'municipio', [293.795, 926.9212284, 421.547, 934.9172284], 0, 0),
    (2, 'estado', [429.551, 925.4292284, 547.248, 933.3872284], 0, 0),
    (2, 'subtotal', [74.699, 707.1212284, 173.254, 720.6762284], 2, 0),
    (2, 'iva', [207.364, 704.5782284, 308.943, 719.1582284], 2, 0),
    (2, 'intereses', [354.103, 703.0182284, 452.671, 717.5872284], 2, 0),
    (2, 'total', [488.78, 701.5472284, 573.286, 717.0762284], 2, 0),
    (2, 'letra', [102.768, 687.3572284, 572.197, 702.3182284], 0, 0),
    (3, 'ciudad_firma', [40.57, 210.19151974, 135.813, 217.92451974], 0, 0),
    (3, 'estado_firma', [140.817, 204.7572284, 224.03, 212.4632284], 0, 0),
    (3, 'dia_firma', [237.40070866, 207.83287407, 249.43670866, 215.37087407], 1, 0),
    (3, 'mes_firma', [300.55770866, 206.96587407, 341.66470866, 214.57287407], 1, 0),
    (3, 'ano_firma', [369.72770866, 207.12887407, 387.77870866, 214.68087407], 1, 0),
    (3, 'nombre_proveedor_firma', [45.637, 155.2162284, 294.247, 165.9482284], 1, 0),
    (3, 'nombre_cliente_firma', [319.299, 155.8592284, 567.906, 166.5902284], 1, 0),
]

# AF_UI AP 0474 V3: rectángulos exactos del clipping y sus matrices cm.
AF_UI_CALIBRADO = [
    (1, 'cliente_no', [228.42729134, 849.4222284, 306.87929134, 862.7872284], 0, 0),
    (1, 'solicitud_no', [360.13829134, 849.1472284, 447.63929134, 862.5292284], 0, 0),
    (1, 'proveedor', [229.32629134, 800.1252284, 364.06929134, 807.9092284], 0, 0),
    (1, 'cliente_nombre', [47.32029134, 789.3172284, 175.02529134, 797.0862284], 0, 0),
    (1, 'proveedor_declaracion', [72.05429134, 605.07687407, 222.88129134, 612.89187407], 0, 0),
    (1, 'escritura', [150.45429134, 594.92687407, 216.82729134, 602.57587407], 0, 0),
    (1, 'escritura_fecha', [260.04329134, 594.70487407, 330.43829134, 602.36187407], 0, 0),
    (1, 'notario', [438.00029134, 594.27587407, 549.61729134, 602.01387407], 0, 0),
    (1, 'notario_no', [120.27229134, 585.89687407, 157.48829134, 593.48987407], 0, 0),
    (1, 'nacionalidad', [192.19829134, 374.05251974, 294.76429134, 381.77251974], 0, 0),
    (1, 'correo', [155.98529134, 364.89751974, 299.77129134, 372.69851974], 0, 0),
    (1, 'telefono', [335.94929134, 364.63551974, 433.48829134, 372.34651974], 0, 0),
    (1, 'rfc', [293.70129134, 354.54551974, 397.27229134, 362.26751974], 0, 0),
    (1, 'calle', [206.21229134, 345.23051974, 483.71529134, 353.29351974], 0, 0),
    (1, 'numero', [516.87729134, 345.09951974, 551.07629134, 352.68551974], 0, 0),
    (1, 'colonia', [59.40929134, 337.69051974, 183.08729134, 345.45151974], 0, 0),
    (1, 'cp', [234.34629134, 337.49151974, 284.63129134, 345.10951974], 0, 0),
    (1, 'municipio', [299.69629134, 337.20851974, 429.40729134, 344.98151974], 0, 0),
    (1, 'estado', [438.43929134, 337.00151974, 534.97229134, 344.70951974], 0, 0),
    (1, 'finado', [48.04229134, 194.31851974, 233.04729134, 202.19951974], 0, 0),
    (1, 'hora_servicio', [374.78629134, 192.94051974, 418.03329134, 200.54451974], 0, 0),
    (1, 'fecha_servicio', [461.24829134, 192.66551974, 558.78629134, 200.37551974], 0, 0),
    (1, 'subtotal', [74.46, 155.05151974, 250.427, 167.58951974], 2, 0),
    (1, 'iva', [280.561, 154.78551974, 386.152, 167.18551974], 2, 0),
    (1, 'total', [418.295, 153.40551974, 572.145, 166.91651974], 2, 0),
    (1, 'letra', [102.576, 138.16451974, 572.110, 151.27651974], 0, 0),
    (2, 'ciudad_firma', [44.59764567, 273.44387407, 165.30064567, 281.01287407], 0, 0),
    (2, 'estado_firma', [171.32364567, 273.40187407, 246.76664567, 280.94787407], 0, 0),
    (2, 'dia_firma', [269.88764567, 273.38087407, 285.99064567, 280.89587407], 1, 0),
    (2, 'mes_firma', [341.29664567, 273.31087407, 420.76264567, 280.85887407], 1, 0),
    (2, 'ano_firma', [450.92464567, 273.28087407, 479.09564567, 280.80187407], 1, 0),
    (2, 'nombre_proveedor_firma', [46.607, 161.97651974, 295.067, 172.25151974], 1, 0),
    (2, 'nombre_cliente_firma', [318.187, 161.83651974, 565.639, 172.11051974], 1, 0),
]

# CH_UI 1025 V4: rectángulos de recorte transformados por cm global y cm local del PDF de referencia.
CH_UI_CALIBRADO = [
    (1, 'cliente_no', [227.34329134,849.13458268,307.81829134,863.69858268], 0, 0),
    (1, 'solicitud_no', [355.413,848.77258268,442.925,863.35458268], 0, 0),
    (1, 'proveedor', [229.25029134,801.40358268,364.01529134,809.33958268], 0, 0),
    (1, 'cliente_nombre', [47.21529134,794.46622835,175.94829134,802.38622835], 0, 0),
    (1, 'proveedor_declaracion', [406.208,612.92522835,562.112,620.91722835], 0, 0),
    (1, 'escritura', [506.764,603.75122835,538.963,611.42622835], 0, 0),
    (1, 'escritura_fecha', [53.152,595.58122835,125.583,603.35922835], 0, 0),
    (1, 'notario', [221.113,595.04322835,334.778,602.92722835], 0, 0),
    (1, 'notario_no', [412.207,595.77722835,448.43,603.46122835], 0, 0),
    (1, 'nacionalidad', [186.456,392.62851969,251.857,400.39051969], 0, 0),
    (1, 'correo', [151.228,383.34051969,271.955,391.24551969], 0, 0),
    (1, 'telefono', [307.146,382.99351969,406.747,390.84451969], 0, 0),
    (1, 'rfc', [290.025,373.78551969,395.663,381.65151969], 0, 0),
    (1, 'calle', [217.578,364.30351969,491.207,372.60151969], 0, 0),
    (1, 'numero', [524.57135433,364.16851969,540.68035433,371.80451969], 0, 0),
    (1, 'colonia', [53.588,357.70816536,167.276,365.59516536], 0, 0),
    (1, 'cp', [220.574,354.59951969,273.905,362.33051969], 0, 0),
    (1, 'municipio', [293.002,354.22651969,418.76,362.14451969], 0, 0),
    (1, 'estado', [428.804,353.90051969,545.508,361.79551969], 0, 0),
    (1, 'finado', [42.15,197.49816536,200.119,205.50116536], 0, 0),
    (1, 'hora_servicio', [346.16335433,193.19751969,368.31235433,200.85051969], 0, 0),
    (1, 'fecha_servicio', [416.404,192.96151969,462.698,200.67751969], 0, 0),
    (1, 'subtotal', [68.56270866,145.71751969,225.54370866,159.46651969], 2, 0),
    (1, 'iva', [255.69770866,145.29251969,390.54270866,158.98551969], 2, 0),
    (1, 'total', [422.71070866,144.83951969,566.60870866,158.55651969], 2, 0),
    (1, 'letra', [96.69170866,126.36051969,566.57570866,141.94151969], 0, 0),
    (2, 'ciudad_firma', [41.893,260.78416536,144.505,268.44816536], 0, 0),
    (2, 'estado_firma', [151.537,260.71016536,241.072,268.36416536], 0, 0),
    (2, 'dia_firma', [257.34135433,260.68616536,270.42635433,268.28116536], 1, 0),
    (2, 'mes_firma', [319.70735433,260.63616536,335.81035433,268.23316536], 1, 0),
    (2, 'ano_firma', [362.96135433,260.59916536,383.08735433,268.20016536], 1, 0),
    (2, 'nombre_proveedor_firma', [45.801,163.45781103,294.28,173.89881103], 1, 0),
    (2, 'nombre_cliente_firma', [319.418,163.24881103,566.89,173.68981103], 1, 0),
]
CH_UI_BASES = {
    'cliente_no': (228.54329134, 153.62741732, 8, 'QA-990003'),
    'solicitud_no': (356.613, 153.98041732, 8, 'SV-2026-990003'),
    'proveedor': (230.45029134, 204.23841732, 6.3, 'Ana Ríos Demo'),
    'cliente_nombre': (48.41529134, 211.18377165, 6.3, 'Elena Luna Prueba'),
    'proveedor_declaracion': (407.408, 392.68877165, 6.3, 'Ana Ríos Demo'),
    'escritura': (507.964, 402.02077165, 6.3, '24,680'),
    'escritura_fecha': (54.352, 410.13977165, 6.3, '12/01/2024'),
    'notario': (222.313, 410.62477165, 6.3, 'Mario Sol Demo'),
    'notario_no': (413.407, 409.99077165, 6.3, '42'),
    'nacionalidad': (187.656, 613.10048031, 6.3, 'Mexicana'),
    'correo': (152.428, 622.31648031, 6.3, 'elena@example.com'),
    'telefono': (308.346, 622.69048031, 6.3, '000 000 0000'),
    'rfc': (291.225, 631.89148031, 6.3, 'XAXX010101000'),
    'calle': (218.778, 641.15748031, 6.3, 'Paseo de Prueba'),
    'numero': (525.77135433, 641.62348031, 6.3, '125'),
    'colonia': (54.788, 647.95783464, 6.3, 'Colonia Demo'),
    'cp': (221.774, 651.14448031, 6.3, '00000'),
    'municipio': (294.202, 651.42448031, 6.3, 'Monterrey'),
    'estado': (430.004, 651.76148031, 6.3, 'Nuevo León'),
    'finado': (43.35, 808.10983464, 6.3, 'David Luna Demo'),
    'hora_servicio': (347.36335433, 812.58548031, 6.3, '14:30'),
    'fecha_servicio': (417.604, 812.79048031, 6.3, '28/12/2026'),
    'subtotal': (184.31170866, 857.45248031, 8, '$25,000.00'),
    'iva': (353.75870866, 857.90548031, 8, '$4,000.00'),
    'total': (525.37670866, 858.34648031, 8, '$29,000.00'),
    'letra': (97.89170866, 875.89248031, 8, 'VEINTINUEVE MIL PESOS 00/100 M.N.'),
    'ciudad_firma': (43.093, 744.99383464, 6.3, 'Monterrey'),
    'estado_firma': (152.737, 745.07283464, 6.3, 'Nuevo León'),
    'dia_firma': (260.54835433, 745.04883464, 6, '16'),
    'mes_firma': (324.64535433, 744.99583464, 5.6, '12'),
    'ano_firma': (366.35235433, 745.13383464, 6, '2026'),
    'nombre_proveedor_firma': (144.632, 841.16118897, 7.2, 'Ana Ríos Demo'),
    'nombre_cliente_firma': (412.334, 841.37018897, 7.2, 'Elena Luna Prueba'),
}

for name, spec in expected.items():
    pdf=root/(name+'.pdf')
    r=PdfReader(pdf,strict=True)
    assert len(r.pages)==spec['pages'],name
    actual=[]
    values={}
    for index,p in enumerate(r.pages,1):
        assert list(map(float,p.mediabox))==[0,0,612,1008],name
        assert not p.get_contents().get_data().strip(),name
        for ref in p.get('/Annots',[]):
            w=ref.get_object()
            assert w['/Subtype']=='/Widget' and w['/FT']=='/Tx'
            assert int(w['/F'])&4 and not int(w['/Ff'])&1
            assert int(w['/BS']['/W'])==0 and list(w['/Border'])==[0,0,0]
            assert '/N' in w['/AP']
            actual.append((index,str(w['/T']),list(map(float,w['/Rect'])),int(w.get('/Q',0)),int(w.get('/Ff',0))))
            values[str(w['/T'])]=str(w.get('/V',''))
    assert len(r.get_fields())==len(spec['fields'])==len(actual),name
    for a,e in zip(actual,spec['fields']):
        assert a[0]==e[0] and a[1]==e[1] and a[2]==e[2:6] and a[3]==e[7] and a[4]==e[8],(name,a,e)
    if name=='AF_PREVISION':
        assert actual==AF_APODACA, 'Calibración Apodaca: rectángulos exactos'
        print('PASS AF_PREVISION: 32 campos coinciden con PDF calibrado de Apodaca')
    if name in ('AF_UI','CH_UI','LOTE','TOTAL_SERVICE'):
        reference={'AF_UI':AF_UI_CALIBRADO,'CH_UI':CH_UI_CALIBRADO,'LOTE':LOTE_CALIBRADO,'TOTAL_SERVICE':TOTAL_SERVICE_CALIBRADO}[name]
        assert actual==reference, (name,'rectángulos exactos del PDF de calibración')
        print('PASS',name,len(reference),'campos coinciden con PDF calibrado')
    if name=='TOTAL_SERVICE':
        assert not r.pages[3].get('/Annots') and not r.pages[3].get_contents().get_data().strip(), 'TS página 4 en blanco'
    for campo,valor in spec['fechaAprobacion'].items():
        assert values[campo]==valor,(name,campo,values.get(campo),valor)
    # Datos confirmados en los campos existentes; el número de escritura
    # no fue proporcionado y no se inventa.
    fijos={'escritura_fecha':'9-mayo-2018','notario':'Gustavo Escamilla Flores',
           'notario_no':'No. 26','ciudad_firma':'Monterrey','estado_firma':'Nuevo Leon'}
    esperados={'AF_PREVISION':set(),'LOTE':set(),'CH_PREVISION':{'ciudad_firma','estado_firma'},
               'AF_UI':set(fijos),'CH_UI':set(fijos),'TOTAL_SERVICE':set(fijos)}[name]
    assert set(values)&set(fijos)==esperados
    for campo in esperados:
        assert values[campo]==fijos[campo],(name,campo,values[campo])
    if 'escritura' in values: assert not values['escritura']
    assert values['solicitud_no']=='SV-2026-999999'
    assert values['total']=='$60,000.00'
    assert values['subtotal']=='$51,724.14' and values['iva']=='$8,275.86' and values['cliente_no']==spec['referencia']
    if 'intereses' in values: assert values['intereses']=='$0.00'
    assert values['nombre_proveedor_firma']=='Ing. Gabriel Guerra Meyer'
    assert 'MUÑOZ' in values['nombre_cliente_firma']
    text=subprocess.check_output(['pdftotext','-layout',str(pdf),'-'],text=True)
    assert '60,000.00' in text and 'Guerra Meyer' in text and 'MUÑOZ' in text,(name,text)
    if spec['referencia']: assert spec['referencia'] in text,(name,text)
    for campo in esperados:
        assert fijos[campo] in text,(name,campo,'dato no visible en impresión')
    print('PASS datos fijos contractuales',name,len(esperados),'campos existentes')
    subprocess.run(['pdftoppm','-f','1','-l',str(spec['pages']),'-r','100','-png',str(pdf),str(root/name)],check=True)
    print('PASS PDF editable / coordenadas / valores / render',name)
print('PASS 6 PDFs, 16 paginas, 192 campos')

# Caso de control: validar valores reales de los cuatro campos, no solo el SVG.
for template, expected_fields in {'LOTE':{'cliente_no':'ORO-831-Q','subtotal':'$93,103.45','iva':'$14,896.55','intereses':'$36,064.35','total':'$144,064.35'},'AF_PREVISION':{'cliente_no':'VI-ATMETBA-4409','subtotal':'$25,689.66','iva':'$4,110.34','intereses':'$9,951.24','total':'$39,751.24'}}.items():
    reader=PdfReader(root/('CONTROL_000071_'+template+'.pdf'),strict=True)
    fields=reader.get_fields()
    for key,value in expected_fields.items(): assert str(fields[key].get('/V',''))==value,(template,key,fields[key].get('/V'),value)
    print('PASS CONTROL PDF 000071',template,expected_fields)

# Casos calculados independientemente: precio por componente, interés con IVA
# de financiamiento, y ajuste de centavos. Comprobar el formulario y el render.
from decimal import Decimal
def moneda(cents):
    return f'${Decimal(cents)/100:,.2f}'
cases={
    3:(12214196,[
        (5000000,800000,307095,6107095),
        (2500000,400000,153550,3053550),
        (2500000,400000,153551,3053551),
    ]),
    4:(10529485,[
        (3448276,551724,211792,4211792),
        (2586207,413793,158847,3158847),
        (1724138,275862,105896,2105896),
        (862069,137931,52950,1052950),
    ]),
}
for count,(global_total,components) in cases.items():
    actual_total=0
    for i,row in enumerate(components,1):
        pdf=root/f'MULTI_{count}_{i}.pdf'
        r=PdfReader(pdf,strict=True)
        fields=r.get_fields()
        for key,num in zip(('subtotal','iva','intereses','total'),row):
            assert str(fields[key]['/V'])==moneda(num),(count,i,key,fields[key]['/V'])
        assert sum(row[:3])==row[3]
        assert str(fields['total']['/V'])!=moneda(global_total)
        assert fields['letra']['/V']
        actual_total+=int(Decimal(str(fields['total']['/V']).replace('$','').replace(',',''))*100)
        text=subprocess.check_output(['pdftotext','-layout',str(pdf),'-'],text=True)
        for num in row:
            assert moneda(num) in text,(count,i,num)
        assert moneda(global_total) not in text
    assert actual_total==global_total
    print(f'PASS {count} PDFs financiados: campos, apariencia y suma individual exacta {moneda(global_total)}')

# Comprobar los 33 campos en un formulario completo, sin datos de clientes.
pdf=root/'AF_UI_33_CAMPOS_QA.pdf'
reader=PdfReader(pdf,strict=True)
assert len(reader.pages)==2 and len(reader.get_fields())==33
printed=subprocess.check_output(['pdftotext','-layout',str(pdf),'-'],text=True)
actual=[]
for pg,page in enumerate(reader.pages,1):
    assert not page.get_contents().get_data().strip()
    for ref in page['/Annots']:
        w=ref.get_object()
        i=len(actual)+1
        actual.append((pg,str(w['/T']),list(map(float,w['/Rect'])),int(w.get('/Q',0)),int(w.get('/Ff',0))))
        valor=f'Q{i:02d}'
        assert str(w['/V'])==valor and str(reader.get_fields()[w['/T']]['/V'])==valor
        assert valor in printed and w['/AP']['/N'].get_data().strip()
assert actual==AF_UI_CALIBRADO
subprocess.run(['pdftoppm','-f','1','-l','2','-r','100','-png',str(pdf),str(root/'AF_UI_33_CAMPOS_QA')],check=True)
print('PASS AF_UI AP 0474 V3: 33 campos editables, exactos y visibles; 2 páginas Legal sin fondo')

# V4: 33 líneas base impresas y posiciones de la vista web reproducen la prueba ficticia.
import re
pdf=root/'CH_UI_33_CAMPOS_QA.pdf'
reader=PdfReader(pdf,strict=True)
assert len(reader.pages)==2 and len(reader.get_fields())==33
vista=json.loads((root/'CH_UI_vista.json').read_text())
lines={line['campo']:line for page in vista.values() for line in page}
assert len(lines)==33
actual=[]
for pg,page in enumerate(reader.pages,1):
    assert list(map(float,page.mediabox))==[0,0,612,1008]
    assert not page.get_contents().get_data().strip()
    for ref in page['/Annots']:
        w=ref.get_object()
        key=str(w['/T']); rect=list(map(float,w['/Rect']))
        bx,by,size,text=CH_UI_BASES[key]
        actual.append((pg,key,rect,int(w.get('/Q',0)),int(w.get('/Ff',0))))
        assert str(w['/V'])==text and str(reader.get_fields()[key]['/V'])==text
        ap=w['/AP']['/N'].get_data().decode('ascii')
        coords=re.search(r'1 0 0 1 ([\d.]+) ([\d.]+) Tm',ap)
        assert coords,(key,ap)
        x=rect[0]+float(coords[1]); y=1008-rect[1]-float(coords[2])
        assert abs(x-bx)<.002 and abs(y-by)<.002,(key,x,y,bx,by)
        assert abs(lines[key]['x']-bx)<.002 and abs(lines[key]['y']-by)<.002 and lines[key]['size']==size and lines[key]['texto']==text, key
assert actual==CH_UI_CALIBRADO
subprocess.run(['pdftoppm','-f','1','-l','2','-r','100','-png',str(pdf),str(root/'CH_UI_33_CAMPOS_QA')],check=True)
print('PASS CH_UI 1025 V4: 33 campos editables, coordenadas, líneas base PDF y vista exactas; 2 páginas Legal sin fondo')
