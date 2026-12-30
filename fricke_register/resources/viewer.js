(() => {
    const labels = document.currentScript.dataset;
    const clean = s => s.trim().replace(/[:：]\s*$/, '').trim().toLocaleLowerCase();
    const generic = [labels.note,labels.media,'Note','Media object'].map(clean);
    function simplify(scope){
        for(const label of scope.querySelectorAll('.wt-fact-notes .label, .fr-entries .label, .wt-fact-other-attributes .label, .wt-page-content .label, .wt-facts-table .label')){
            if(label.childElementCount || !generic.includes(clean(label.textContent)))continue;
            const sep=label.nextSibling;
            if(sep?.nodeType===Node.TEXT_NODE)sep.textContent=sep.textContent.replace(/^\s*[:：]\s*/,'');
            label.remove();
        }
    }
    simplify(document);
    const listLink=document.querySelector('.menu-list-obje');
    if(listLink){
        const original=listLink.href;
        const url=new URL(original);
        url.searchParams.set('go','1');
        url.searchParams.set('subdirs','1');
        for(const link of document.querySelectorAll('a.menu-list-obje, .fr-shortcuts a')){
            if(link.href!==original)continue;
            link.textContent=labels.label;
            link.href=url.href;
        }
    }
    const main=document.querySelector('.wt-main-container');
    if(main)new MutationObserver(changes=>{
        for(const c of changes) for(const n of c.addedNodes) if(n.nodeType===1)simplify(n);
    }).observe(main,{childList:true,subtree:true});

    const dialog=document.createElement('dialog');
    if(!dialog.showModal)return;
    dialog.className='fr-viewer';
    dialog.setAttribute('aria-label',labels.label);
    const shape={
        prev:'M15 5l-7 7 7 7',next:'M9 5l7 7-7 7',close:'M5 5l14 14M19 5L5 19',
        plus:'M4 12h16M12 4v16',minus:'M4 12h16'
    };
    const icon=k=>'<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'+shape[k]+'"/></svg>';
    dialog.innerHTML='<div class="fr-bar"><button class="prev">'+icon('prev')+'</button><output></output><button class="next">'+icon('next')+'</button><button class="zoom">'+icon('plus')+'</button><button class="exit" autofocus>'+icon('close')+'</button></div><div class="fr-stage"></div><div class="fr-caption"><span></span><a></a></div>';
    document.body.append(dialog);
    const find=s=>dialog.querySelector(s);
    const stage=find('.fr-stage'),zoom=find('.zoom');
    let links=[],pos=0,words,source,zoomed=false;
    const setLabel=(button,text)=>{button.title=text;button.setAttribute('aria-label',text)};
    function magnify(value){
        zoomed=value;
        stage.classList.toggle('magnify',value);
        zoom.innerHTML=icon(value?'minus':'plus');
        setLabel(zoom,value?words.fit:words.zoom);
        stage.scrollTo(0,0);
        if(value) stage.scrollTo((stage.scrollWidth-stage.clientWidth)/2,(stage.scrollHeight-stage.clientHeight)/2);
    }
    function show(i){
        pos=(i+links.length)%links.length;
        const link=links[pos],fig=link.closest('figure');
        const kind=link.dataset.kind;
        const content=document.createElement(kind==='image'?'img':kind);
        if(kind==='image')content.alt=link.getAttribute('aria-label');
        else content.controls=true;
        const caption=fig.querySelector('figcaption>span');
        const info=fig.querySelector('.fr-info');
        find('.fr-caption span').textContent=[...caption.children].map(c=>c.textContent).filter(Boolean).join(' · ');
        find('.fr-caption a').textContent=info.title;
        find('.fr-caption a').href=info.href;
        find('output').textContent=(pos+1)+' / '+links.length;
        zoom.hidden=kind!=='image';
        find('.next').disabled=find('.prev').disabled=links.length<2;
        stage.replaceChildren(content);
        magnify(false);
        content.onerror=()=>{
            if(content.parentElement!==stage)return;
            zoom.hidden=true;
            const fallback=info.cloneNode(true);
            fallback.textContent=link.getAttribute('aria-label')+' · '+info.title;
            stage.replaceChildren(fallback);
        };
        if(kind==='image'){
            const preview=link.querySelector('img');
            if(preview?.complete && preview.naturalWidth){
                const placeholder=preview.cloneNode();
                placeholder.className='fr-placeholder';
                stage.prepend(placeholder);
                content.onload=()=>placeholder.remove();
            }
        }
        content.src=link.href;
    }
    document.addEventListener('click',event=>{
        const link=event.target.closest('.fr-preview:not([data-kind=file])');
        if(!link||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
        event.preventDefault();
        source=link;
        const gallery=link.closest('.fr-gallery');
        words=gallery.dataset;
        links=[...gallery.querySelectorAll('.fr-preview:not([data-kind=file])')];
        setLabel(find('.prev'),words.previous);
        setLabel(find('.next'),words.next);
        setLabel(find('.exit'),words.close);
        dialog.showModal();
        show(links.indexOf(link));
    });
    find('.exit').onclick=()=>dialog.close();
    find('.prev').onclick=()=>show(pos-1);
    find('.next').onclick=()=>show(pos+1);
    zoom.onclick=()=>magnify(!zoomed);
    stage.onclick=e=>{if(e.target.tagName==='IMG')magnify(!zoomed)};
    dialog.onclose=()=>{stage.replaceChildren();source?.focus({preventScroll:true});links=[]};
    dialog.onkeydown=e=>{
        if(e.target.matches('audio,video')||zoomed)return;
        if(['ArrowRight','ArrowLeft'].includes(e.key)){
            e.preventDefault();show(pos+(e.key==='ArrowRight'?1:-1));
        }
    };
    let start=null;
    stage.ontouchstart=e=>{start=e.touches.length===1&&!zoomed&&e.target.tagName==='IMG'?e.touches[0]:null};
    stage.ontouchend=e=>{
        if(!start||e.touches.length)return;
        const end=e.changedTouches[0], dx=end.clientX-start.clientX;
        if(Math.abs(dx)>55&&Math.abs(dx)>1.5*Math.abs(end.clientY-start.clientY))show(pos+(dx<0?1:-1));
        start=null;
    };
})();
