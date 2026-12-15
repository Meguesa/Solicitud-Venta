// Both files are parsed in the browser. The local original is never uploaded.
// The print link targets the independent, original PDF generated without background.
const box=document.getElementById('visor');
const file=document.getElementById('visorFile'),show=document.getElementById('visorFondo'),opacity=document.getElementById('visorOpacidad');
const prev=document.getElementById('visorPrev'),next=document.getElementById('visorNext'),label=document.getElementById('visorPagina');
const status=document.getElementById('visorEstado'),scene=document.getElementById('visorEscena'),sheet=document.getElementById('visorHoja');
const base=document.getElementById('visorBase'),fields=document.getElementById('visorCampos');
let lib,overlay,background=null,index=1,busy=false,hasBackground=false;
const path=new URL('./pdfjs/',import.meta.url);
const options={isEvalSupported:false,enableXfa:false,useWasm:false,disableWorkerRendering:true,
    standardFontDataUrl:new URL('standard_fonts/',path).href,useSystemFonts:true};
const message=t=>{status.textContent=t;};
const sameSize=(a,b)=>Math.abs(a.width-b.width)<=0.5&&Math.abs(a.height-b.height)<=0.5;
function controls(){
    file.disabled=busy||!overlay;prev.disabled=busy||!overlay||index<=1;next.disabled=busy||!overlay||index>=overlay.numPages;
    show.disabled=busy||!hasBackground;opacity.disabled=busy||!hasBackground;
}
function toggle(){base.style.visibility=hasBackground&&show.checked?'visible':'hidden';base.style.opacity=String(Number(opacity.value)/100);}
function dimensions(v){return (v.width*25.4/72).toFixed(1)+' × '+(v.height*25.4/72).toFixed(1)+' mm';}
async function load(data){return lib.getDocument({...options,data:new Uint8Array(data)}).promise;}
async function render(){
    const p=await overlay.getPage(index);
    const vp=p.getViewport({scale:1});
    const scale=Math.min(2.2,1500/vp.width,2400/vp.height);
    const viewport=p.getViewport({scale});
    const w=Math.ceil(viewport.width),h=Math.ceil(viewport.height);
    for(const c of [base,fields]){c.width=w;c.height=h;}
    sheet.style.width=Math.round(vp.width*1.3)+'px';sheet.style.aspectRatio=vp.width+' / '+vp.height;
    const fctx=fields.getContext('2d',{alpha:true});
    // The overlay's page content is blank; widget appearances supply the text.
    await p.render({canvas:fields,canvasContext:fctx,viewport,annotationMode:lib.AnnotationMode.ENABLE,background:'rgba(0,0,0,0)'}).promise;
    hasBackground=false;
    if(background){
        const original=await background.getPage(index),ov=original.getViewport({scale:1});
        if(!sameSize(vp,ov)||p.rotate!==original.rotate)throw Error('Tamaño u orientación incompatibles en página '+index+'. Sobreimpresión: '+dimensions(vp)+'. Original: '+dimensions(ov)+'.');
        const bctx=base.getContext('2d',{alpha:true});
        await original.render({canvas:base,canvasContext:bctx,viewport:original.getViewport({scale}),annotationMode:lib.AnnotationMode.DISABLE,background:'#fff'}).promise;
        hasBackground=true;
    }
    toggle();scene.hidden=false;label.textContent='Página '+index+' de '+overlay.numPages;
    message(hasBackground?'Superposición a escala de página · '+dimensions(vp)+'. Revisa todos los campos.':'Sobreimpresión sin fondo · '+dimensions(vp)+'. Selecciona el contrato original en blanco para comparar.');
}
async function changePage(delta){
    if(busy||!overlay)return;busy=true;controls();try{index=Math.max(1,Math.min(overlay.numPages,index+delta));await render();}
    catch(e){hasBackground=false;toggle();message('No se pudo verificar esta página. '+(e?.message||''));}finally{busy=false;controls();}
}
file.addEventListener('change',async()=>{
    if(busy||!overlay)return;
    const selected=file.files?.[0];if(!selected)return;
    busy=true;hasBackground=false;toggle();controls();let candidate=null;
    try{
        if(selected.size>50*1024*1024)throw Error('El PDF supera 50 MB.');
        message('Verificando dimensiones y páginas del contrato local…');
        candidate=await load(await selected.arrayBuffer());
        if(candidate.numPages!==overlay.numPages)throw Error('Número de páginas diferente: original '+candidate.numPages+', sobreimpresión '+overlay.numPages+'.');
        for(let i=1;i<=overlay.numPages;i++){
            const a=await overlay.getPage(i),b=await candidate.getPage(i),av=a.getViewport({scale:1}),bv=b.getViewport({scale:1});
            if(!sameSize(av,bv)||a.rotate!==b.rotate)throw Error('Página '+i+' incompatible. Sobreimpresión: '+dimensions(av)+'. Original: '+dimensions(bv)+'. No se ajustará ni deformará el papel.');
        }
        if(background)await background.destroy();background=candidate;candidate=null;show.checked=true;index=1;await render();
    }catch(e){
        if(candidate)await candidate.destroy().catch(()=>{});
        if(background)await background.destroy().catch(()=>{});background=null;hasBackground=false;toggle();file.value='';
        await render().catch(()=>{});message('Fondo no aplicado. '+(e?.message||'Selecciona el PDF original correcto.'));
    }finally{busy=false;controls();}
});
prev.addEventListener('click',()=>changePage(-1));next.addEventListener('click',()=>changePage(1));
show.addEventListener('change',toggle);opacity.addEventListener('input',toggle);
(async()=>{
    busy=true;controls();
    try{
        lib=await import(new URL('pdf.min.mjs',path).href);lib.GlobalWorkerOptions.workerSrc=new URL('pdf.worker.min.mjs',path).href;
        const u=new URL(box.dataset.pdf,location.href);if(u.origin!==location.origin)throw Error('Origen no autorizado.');
        const response=await fetch(u,{credentials:'same-origin',cache:'no-store'});
        if(!response.ok||!String(response.headers.get('content-type')).startsWith('application/pdf'))throw Error('No se pudo obtener el PDF autorizado.');
        overlay=await load(await response.arrayBuffer());await render();
    }catch(e){message('No fue posible cargar el visor. El PDF sin fondo sigue disponible en el botón de impresión.');}
    finally{busy=false;controls();}
})();
