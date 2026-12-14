from pathlib import Path
import json, sys, subprocess
from pypdf import PdfReader
root=Path(sys.argv[1])
expected=json.loads((root/'expected.json').read_text())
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
    assert values['solicitud_no']=='SV-2026-999999'
    assert values['total']=='$60,000.00'
    assert values['subtotal']=='$51,724.14' and values['iva']=='$8,275.86' and values['cliente_no']==''
    if 'intereses' in values: assert values['intereses']=='$0.00'
    assert values['nombre_proveedor_firma']=='Ing. Gabriel Guerra Meyer'
    assert 'MUÑOZ' in values['nombre_cliente_firma']
    if name=='CH_PREVISION':
        for campo,valor in spec['fechaPropuesta'].items(): assert values[campo]==valor,(name,campo)
        assert values['ciudad_firma']==values['estado_firma']==''
        assert r.trailer['/Root']['/ViewerPreferences']['/PrintScaling']=='/None'
        assert len(r.pages)==4 and not r.pages[1].get('/Annots') and not r.pages[3].get('/Annots')
    text=subprocess.check_output(['pdftotext','-layout',str(pdf),'-'],text=True)
    assert '60,000.00' in text and 'Guerra Meyer' in text and 'MUÑOZ' in text,(name,text)
    subprocess.run(['pdftoppm','-f','1','-l',str(spec['pages']),'-r','100','-png',str(pdf),str(root/name)],check=True)
    print('PASS PDF editable / coordenadas / valores / render',name)
print('PASS 6 PDFs, 16 paginas, 192 campos')
