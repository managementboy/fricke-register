(() => {
    const trees = [...document.querySelectorAll('.kin-tree')];
    if (!trees.length) return;
    const ns = 'http://www.w3.org/2000/svg';
    function paint(tree) {
        const svg = tree.querySelector('svg');
        const origin = tree.getBoundingClientRect();
        const scale = origin.width / tree.offsetWidth;
        if (!scale) return;
        svg.replaceChildren();
        const nodes = new Map();
        tree.querySelectorAll('.kin-person').forEach(node => {
            const box = node.getBoundingClientRect();
            const x = (box.left - origin.left) / scale;
            const y = (box.top - origin.top) / scale;
            nodes.set(node.dataset.person, {x,y,right:x+node.offsetWidth,bottom:y+node.offsetHeight,
                cx:x+node.offsetWidth/2,cy:y+node.offsetHeight/2});
        });
        function shape(tag, attrs, tone) {
            const el = document.createElementNS(ns,tag);
            for (const [k,v] of Object.entries(attrs)) el.setAttribute(k,v);
            el.setAttribute('class',tone);
            svg.append(el);
        }
        const byX = (a,b) => a.cx-b.cx;
        const resolve = ids => ids.map(id=>nodes.get(id)).filter(Boolean).sort(byX);
        for (const [parents, children] of JSON.parse(tree.dataset.edges)) {
            const [a,b] = resolve(parents);
            const kids = resolve(children);
            if (!a) continue;
            const tone = b ? 'pair' : 'single';
            const line = d => shape('path',{d},tone);
            const x = b ? (a.right+b.x)/2 : a.cx;
            const y = b ? a.cy : a.bottom;
            if (b) {
                line('M'+a.right+' '+y+'H'+b.x);
                shape('circle',{cx:x,cy:y,r:4},tone);
            }
            if (!kids.length) continue;
            const rail = Math.min(...kids.map(k=>k.y))- (b ? 46 : 30);
            line('M'+x+' '+y+'V'+rail+'M'+Math.min(x,kids[0].cx)+' '+rail+'H'+Math.max(x,kids.at(-1).cx));
            for (const k of kids) {
                line('M'+k.cx+' '+rail+'V'+k.y);
                shape('circle',{cx:k.cx,cy:k.y-2,r:3},tone);
            }
        }
    }
    // Measure in card pitches so the same layout works at every card width.
    function plan(tree) {
        const rows = [...tree.querySelectorAll('.kin-generation')];
        const ids = rows.map(row => [...row.children].map(node => node.dataset.person));
        const edges = JSON.parse(tree.dataset.edges);
        const starts = [0];
        function midpoint(row, members) {
            const slots = members.map(id => row.indexOf(id));
            return (Math.min(...slots) + Math.max(...slots)) / 2;
        }
        for (let i=1; i<rows.length; i++) {
            // The primary union anchors the row. Other branches retain their own rails.
            const edge = edges.find(([parents,kids]) => kids.length &&
                parents.every(id => ids[i-1].includes(id)) && kids.every(id => ids[i].includes(id)));
            const delta = edge ? midpoint(ids[i-1],edge[0]) - midpoint(ids[i],edge[1])
                : (ids[i-1].length - ids[i].length)/2;
            starts.push(starts[i-1] + delta);
        }
        const left = Math.min(...starts);
        const right = Math.max(...starts.map((start,i) => start + ids[i].length));
        const offsets = starts.map((start,i) => start + (ids[i].length-left-right)/2);
        return {tree, groups:grouped(tree), rows, offsets, columns:right-left};
    }
    // Build an alternative layout directly from the same authorized family edges.
    function grouped(tree) {
        const people = new Map([...tree.querySelectorAll('.kin-person')].map(a=>[a.dataset.person,a]));
        const groups = document.createElement('div');
        groups.className='kin-groups';
        groups.hidden=true;
        const make = (cls, ids) => {
            const row = document.createElement('div');
            row.className=cls;
            ids.forEach(id=>{
                const link = people.get(id);
                if (link) row.append(link.cloneNode(true));
            });
            return row;
        };
        for (const [adults,kids] of JSON.parse(tree.dataset.edges)) {
            const unit=document.createElement('div');
            unit.className='kin-unit';
            unit.append(make('kin-adults',adults));
            if(kids.length) {
                const list=make('kin-kids',kids);
                unit.append(list);
                if(kids.length>4) {
                    const focus=list.querySelector('[aria-current]');
                    if(focus) list.prepend(focus);
                    const toggle=document.createElement('button');
                    toggle.type='button';
                    toggle.className='kin-expand';
                    const update=expanded=>{
                        list.classList.toggle('kin-short',!expanded);
                        toggle.setAttribute('aria-expanded',String(expanded));
                        toggle.textContent=expanded?mode.dataset.less:mode.dataset.more+' ('+kids.length+')';
                    };
                    toggle.onclick=()=>update(toggle.getAttribute('aria-expanded')!=='true');
                    update(false);
                    unit.append(toggle);
                }
            }
            groups.append(unit);
        }
        tree.after(groups);
        return groups;
    }
    const mode=document.getElementById('kin-mode');
    let byFamily=false;
    const plans=trees.map(plan);
    function fit(){
        let anyDiagram=false;
        for(const {tree,groups,columns,rows,offsets} of plans){
            const width=tree.parentElement.clientWidth;
            if(!width) continue;
            const margin=width<600?6:20;
            const gap=width<600?16:width<920?24:40;
            const needed=width<440?102:width<650?132:166;
            const usable=width-margin;
            const size=Math.min(258,Math.floor((usable-(columns-1)*gap)/columns));
            const fits=size>=needed;
            anyDiagram ||= fits;
            tree.hidden=byFamily || !fits;
            groups.hidden=!tree.hidden;
            if(tree.hidden)continue;
            rows.forEach((row,i) => {
                const delta = 2*offsets[i]*(size+gap);
                row.style.paddingInline = Math.max(0,delta)+'px '+Math.max(0,-delta)+'px';
            });
            tree.classList.toggle('kin-small',size<196);
            tree.style.setProperty('--space',gap+'px');
            tree.style.setProperty('--node',size+'px');
            tree.style.paddingInline=margin/2+'px';
            paint(tree);
        }
        if(mode) mode.hidden=!anyDiagram;
    }
    if(mode) mode.onclick=()=>{
        byFamily=!byFamily;
        mode.setAttribute('aria-pressed',String(byFamily));
        fit();
    };
    const observer = new ResizeObserver(fit);
    for(const tree of trees)observer.observe(tree.parentElement);
    fit();
    document.fonts.ready.then(fit);
})();
