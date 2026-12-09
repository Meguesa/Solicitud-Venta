(() => {
'use strict';
const search=document.getElementById('buscar'),groups=[...document.querySelectorAll('.group')],cards=[...document.querySelectorAll('.topic')];
const normalized=s=>String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
search.addEventListener('input',()=>{
 const terms=normalized(search.value).trim().split(/\s+/).filter(Boolean);let count=0;
 for(const card of cards){card.hidden=!terms.every(t=>normalized(card.dataset.search).includes(t));if(!card.hidden)count++;else for(const v of card.querySelectorAll('video'))v.pause();}
 for(const group of groups)group.hidden=!group.querySelector('.topic:not([hidden])');
 document.getElementById('conteo').textContent=count+' tema(s) de ayuda';
 document.getElementById('sin-resultados').hidden=count!==0;
});
for(const d of document.querySelectorAll('.topic details'))d.addEventListener('toggle',()=>{
 for(const v of d.querySelectorAll('video')){if(d.open&&!v.getAttribute('src'))v.src=v.dataset.src;if(!d.open)v.pause();}
});
for(const video of document.querySelectorAll('video'))video.addEventListener('play',()=>{for(const other of document.querySelectorAll('video'))if(other!==video)other.pause();});
const target=document.getElementById(location.hash.slice(1));
if(target?.classList.contains('topic')){const d=target.querySelector('details');if(d)d.open=true;target.scrollIntoView();}
})();
