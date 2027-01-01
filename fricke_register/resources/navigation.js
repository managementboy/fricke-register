(() => {
    for (const icon of document.head.querySelectorAll('link[data-fricke]')) {
        document.head.querySelectorAll('link[rel="' + icon.rel + '"]:not([data-fricke])').forEach(old => old.remove());
    }
    const nav = document.querySelector('.wt-primary-navigation');
    if (!nav || nav.dataset.register) return;
    nav.dataset.register = 'ready';
    const tree = nav.querySelector('.menu-tree > a:not(.dropdown-toggle)');
    const title = document.querySelector('.wt-site-title');
    if (tree && title) {
        const home = document.createElement('a');
        home.href = tree.href;
        home.textContent = title.textContent;
        title.replaceChildren(home);
    }
    const finder = document.querySelector('.fr-finder');
    const chart = nav.querySelector('a.menu-chart-tree');
    const chartUrl = chart && new URL(chart.href);
    const picker = document.currentScript.dataset.picker;
    const needsPerson = picker && chartUrl?.searchParams.get('xref') === picker;
    const exploring = document.querySelector('.fr-explorer');
    if (exploring && chartUrl) {
        chartUrl.searchParams.set('xref',new URL(location.href).searchParams.get('xref'));
        chart.href = chartUrl.href;
    } else if (needsPerson && tree) {
        chart.href = tree.href.split('#')[0] + '#choose-tree';
    }
    if (finder) {
        for (const item of ['list-indi', 'list-fam', 'chart-tree', 'list-obje']) {
            const source = nav.querySelector('a.menu-' + item);
            if (!source) continue;
            const link = document.createElement('a');
            link.href = source.href;
            link.textContent = source.textContent.trim();
            finder.querySelector('.fr-shortcuts').append(link);
        }
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'fr-toggle';
    button.textContent = document.currentScript.dataset.menu;
    button.setAttribute('aria-expanded', 'false');
    const header=nav.closest('.wt-header-content');
    const mobile=matchMedia('(max-width:940px)');
    const panel=document.createElement('dialog');
    panel.id='fr-menu';
    panel.className='fr-mobile';
    panel.setAttribute('aria-label',button.textContent);
    const bar=document.createElement('div');
    bar.className='fr-menu-bar';
    const heading=document.createElement('strong');
    heading.textContent=button.textContent;
    const close=document.createElement('button');
    close.type='button';
    close.autofocus=true;
    close.textContent=document.currentScript.dataset.close;
    bar.append(heading,close);
    panel.append(bar);
    document.body.append(panel);
    button.setAttribute('aria-controls',panel.id);
    button.setAttribute('aria-haspopup','dialog');
    const shortcuts=document.createElement('nav');
    shortcuts.className='fr-dock';
    shortcuts.setAttribute('aria-label',heading.textContent);
    document.body.append(shortcuts);
    const labels={
        de:['Baum','Personen','Suche'],
        en:['Tree','People','Search'],
        es:['Árbol','Personas','Buscar']
    }[document.documentElement.lang.split('-')[0]];
    function addShortcut(item,label,path){
        item.textContent=label;
        const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
        svg.setAttribute('viewBox','0 0 24 24');
        svg.setAttribute('aria-hidden','true');
        const line=document.createElementNS(svg.namespaceURI,'path');
        line.setAttribute('d',path);
        svg.append(line);
        item.prepend(svg);
        shortcuts.append(item);
    }
    function destination(source,index,path){
        if(!source)return;
        const link=document.createElement('a');
        link.href=source.href;
        if(index===0 && chart)link.dataset.treeShortcut='';
        if(index===0 ? exploring || location.hash==='#choose-tree' : link.href.split('#')[0]===location.href.split('#')[0])link.setAttribute('aria-current','page');
        addShortcut(link,labels?.[index]||source.textContent.trim(),path);
    }
    destination(nav.querySelector('a.menu-chart-tree')||tree,0,'M9 2h6v5H9z M12 7v5M5 16v-4h14v4M2 16h6v5H2zM16 16h6v5h-6z');
    destination(nav.querySelector('a.menu-list-indi'),1,'M12 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M2 21v-2a6 5 0 0 1 12 0v2M16 4a4 4 0 0 1 0 8M17 14q5 1 5 7');
    destination(nav.querySelector('a.menu-search-general'),2,'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0M15 15l6 6');
    addShortcut(button,button.textContent,'M3 5h18M3 12h18M3 19h18');
    const parts=[header.querySelector('.wt-header-search'),nav,header.querySelector('.wt-secondary-navigation')].filter(Boolean);
    const slots=parts.map(part=>{
        const slot=document.createComment('navigation');
        part.before(slot);
        return slot;
    });
    function updateMenu(){
        if(panel.open)panel.close();
        parts.forEach((part,i)=>{
            if(mobile.matches)panel.append(part);
            else slots[i].after(part);
        });
    }
    button.onclick=()=>{
        panel.showModal();
        panel.scrollTop=0;
        button.setAttribute('aria-expanded','true');
    };
    close.onclick=()=>panel.close();
    panel.addEventListener('close',()=>{
        button.setAttribute('aria-expanded','false');
        for(const part of parts){
            for(const toggle of part.querySelectorAll('.dropdown-toggle.show')){
                window.bootstrap?.Dropdown?.getInstance(toggle)?.hide();
                toggle.classList.remove('show');
                toggle.nextElementSibling?.classList.remove('show');
                toggle.setAttribute('aria-expanded','false');
            }
        }
    });
    panel.addEventListener('shown.bs.dropdown',event=>{
        const link=event.target;
        if(!panel.contains(link))return;
        requestAnimationFrame(()=>{
            const top=link.getBoundingClientRect().top;
            if(top<bar.offsetHeight||top>innerHeight/2)panel.scrollTop+=top-bar.offsetHeight;
        });
    });
    mobile.addEventListener('change',updateMenu);
    updateMenu();
    const person = document.getElementById('fr-jump');
    function selectTree(){
        if(!person || !chartUrl || location.hash!=='#choose-tree')return;
        finder.scrollIntoView({block:'center'});
        person.tomselect?.focus();
        person.tomselect?.open();
    }
    if(person){
        window.addEventListener('hashchange',selectTree);
        window.addEventListener('load',selectTree);
        shortcuts.querySelector('a[href$="#choose-tree"]')?.addEventListener('click',selectTree);
    }
    person?.addEventListener('change', () => {
        if(person.value && chartUrl && location.hash==='#choose-tree'){
            chartUrl.searchParams.set('xref',person.value);
            location.assign(chartUrl.href);
            return;
        }
        if(person.value) location.assign(finder.dataset.route.replace('FRXREF',encodeURIComponent(person.value)));
    });
})();

for (const directory of document.querySelectorAll('.fr-directory')) {
    const list=directory.querySelector('ul');
    const entries=[...list.children];
    const search=directory.querySelector('input');
    const sort=directory.querySelector('select');
    const normalize=s=>s.normalize('NFD').replace(/\p{M}/gu,'').toLocaleLowerCase().trim();
    const names=entries.map(item=>normalize([...item.querySelectorAll('a>span:first-child')].map(e=>e.textContent).join(' ')));
    search.oninput=()=>{
        const term=normalize(search.value);
        let count=0;
        entries.forEach((item,i)=>{
            item.hidden=!names[i].includes(term);
            if(!item.hidden)count++;
        });
        directory.querySelector('output b').textContent=count;
        directory.querySelector('p').hidden=!!count;
    };
    sort.onchange=()=>{
        const order=entries.slice();
        if(sort.value==='za')order.reverse();
        if(['most','least'].includes(sort.value))order.sort((a,b)=>(a.dataset.count-b.dataset.count)*(sort.value==='most'?-1:1));
        const fragment=document.createDocumentFragment();
        order.forEach(item=>fragment.append(item));
        list.replaceChildren(fragment);
    };
}

(() => {
    const selector='table:is(.wt-table-individual,.wt-table-family,.wt-table-source,.wt-table-repository,.wt-table-note,.wt-table-media,.wt-table-location)';
    function format(table){
        if(!table?.tHead || !table.tBodies[0] || !table.matches(selector))return;
        const headings=[...table.tHead.rows[table.tHead.rows.length-1].cells].map(th=>th.title||th.textContent.trim());
        table.classList.add('fr-results');
        for(const row of table.tBodies[0].rows){
            for(const cell of row.cells){
                if(cell.hidden)continue;
                if(cell.colSpan===1 && headings[cell.cellIndex])cell.dataset.field=headings[cell.cellIndex];
                cell.classList.toggle('fr-empty', !cell.textContent.trim() && !cell.querySelector('img,svg,i,a,button,input'));
            }
        }
    }
    const root=document.querySelector('main');
    if(!root)return;
    root.querySelectorAll(selector).forEach(format);
    new MutationObserver(changes=>{
        const tables=new Set();
        for(const change of changes){
            const table=change.target.closest(selector);
            if(table)tables.add(table);
            for(const node of change.addedNodes){
                if(node.nodeType!==1)continue;
                if(node.matches(selector))tables.add(node);
                node.querySelectorAll(selector).forEach(t=>tables.add(t));
            }
        }
        tables.forEach(format);
    }).observe(root,{childList:true,subtree:true});
})();

const reviewQueue = document.querySelector('.fr-review');
if(reviewQueue){
    const search=reviewQueue.querySelector('input');
    const sections=[...reviewQueue.querySelectorAll('section')];
    search.oninput=()=>{
        const term=search.value.trim().toLocaleLowerCase();
        sections.forEach(section=>section.hidden=!section.textContent.toLocaleLowerCase().includes(term));
        reviewQueue.querySelector('p').hidden=sections.some(section=>!section.hidden);
        const bulk=document.querySelector('.fr-bulk');
        if(bulk)bulk.hidden=!!term;
    };
}

(() => {
    const labels=document.currentScript.dataset;
    const host=document.querySelector('.wt-page-content:is(.wt-chart-compact,.wt-chart-family-book,.wt-chart-hourglass,.wt-chart-pedigree,.wt-chart-fan,.wt-timeline-chart),.wt-route-CalendarPage .wt-page-content');
    if(!host)return;
    const toggle=document.createElement('button');
    toggle.type='button';
    toggle.hidden=true;
    toggle.className='btn btn-link fr-scale';
    host.before(toggle);
    let enlarged=false;
    function fit(){
        const calendar=host.querySelector('.wt-calendar-month');
        if(calendar){
            const days=[...calendar.tHead.rows[0].cells].map(th=>th.textContent.trim());
            for(const row of calendar.tBodies[0].rows)for(const td of row.cells)td.dataset.weekday=days[td.cellIndex];
            return;
        }
        if(!host.matches('.wt-chart'))return;
        const nodes=[...host.querySelectorAll(':scope > :is(.wt-chart-compact-table,.wt-chart-family-book,.wt-chart-hourglass,[class^="wt-chart-pedigree-"],.wt-lifespans-scale,.wt-lifespans-individuals),.wt-chart-fan-img')];
        if(!nodes.length)return;
        nodes.forEach(el=>el.style.zoom='');
        const available=host.clientWidth;
        const width=Math.max(...nodes.map(el=>Math.max(el.offsetWidth,el.scrollWidth)));
        if(!available||!width)return;
        toggle.hidden=width<=available+1;
        toggle.textContent=enlarged?labels.reduce:labels.enlarge;
        toggle.setAttribute('aria-pressed',String(enlarged));
        if(!enlarged&&!toggle.hidden){
            const ratio=(available-3)/width;
            nodes.forEach(el=>el.style.zoom=ratio);
        }
    }
    toggle.onclick=()=>{enlarged=!enlarged;fit()};
    let frame;
    function schedule(){cancelAnimationFrame(frame);frame=requestAnimationFrame(fit)}
    new MutationObserver(schedule).observe(host,{childList:true,subtree:true});
    host.addEventListener('load',schedule,true);
    window.addEventListener('resize',schedule);
    document.fonts.ready.then(schedule);
    schedule();
})();

// Follow webtrees' directed edges, retaining the original person menus.
function frRelationship(table){
    const people=[...table.querySelectorAll('td > .wt-chart-box')];
    const start=document.querySelector('.wt-page-options-relationships-chart select[name=xref]')?.value;
    let card=people.find(el=>el.dataset.wtChartXref===start);
    if(!card||people.length<2)return;
    const steps=[card];
    const visited=new Set(steps);
    while(visited.size<people.length){
        const td=card.parentElement;
        const x=td.cellIndex,y=td.parentElement.rowIndex;
        const next=[];
        for(const [dx,dy] of [[0,1],[0,-1],[1,1],[1,-1],[1,0]]){
            const edge=table.rows[y+dy]?.cells[x+dx]?.firstElementChild;
            const target=table.rows[y+dy*2]?.cells[x+dx*2]?.firstElementChild;
            if(!edge||!target?.matches('.wt-chart-box')||visited.has(target))continue;
            const label=edge.firstElementChild?.textContent.trim();
            if(label)next.push([label,target]);
        }
        if(next.length!==1)return;
        const [label,target]=next[0];
        const link=document.createElement('span');
        link.className='fr-degree';
        link.textContent=label;
        steps.push(link,target);
        visited.add(target);
        card=target;
    }
    const path=document.createElement('div');
    path.className='fr-degrees';
    path.append(...steps);
    table.replaceWith(path);
}

(() => {
    const host=document.querySelector('.wt-page-content:is(.wt-chart-relationships,.wt-timeline-chart,.wt-chart-pedigree,.wt-chart-hourglass,.wt-chart-family-book,.wt-chart-compact)');
    if(!host)return;
    function styleChart(){
        const template=document.querySelector('#fr-zoom-options');
        const summary=host.querySelector('.fr-time-scale summary');
        if(template&&summary&&!host.querySelector('.fr-zoom-buttons'))summary.after(template.content.cloneNode(true));
        host.querySelectorAll('.wt-chart-relationships>table').forEach(frRelationship);
        if(host.matches('.wt-chart-pedigree,.wt-chart-hourglass,.wt-chart-family-book')){
            const cards=[...host.querySelectorAll('.wt-chart-box')];
            if(!cards.length)return;
            host.style.removeProperty('--fr-card-height');
            const height=Math.max(90,...cards.map(c=>c.scrollHeight+6));
            host.style.setProperty('--fr-card-height',height+'px');
        }
    }
    new MutationObserver(styleChart).observe(host,{childList:true,subtree:true});
    document.fonts.ready.then(styleChart);
    window.addEventListener('resize',styleChart);
    styleChart();
})();
for(const relatives of document.querySelectorAll('.fr-parents .my-2>.align-self-center:has(>.d-flex)')){
    const title=document.createElement('span');
    title.className='fr-grandparents';
    title.textContent=relatives.closest('.fr-parents').dataset.grandparents;
    relatives.prepend(title);
}
