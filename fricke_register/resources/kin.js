(() => {
    const trails = new WeakMap();
    document.addEventListener('click', async event => {
        const link = event.target.closest('.ft-browser [data-branch], .ft-browser [data-step]');
        if (!link || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const panel = link.closest('.ft-browser');
        event.preventDefault();
        if (panel.getAttribute('aria-busy') === 'true') return;
        const trail = trails.get(panel) || [];
        trails.set(panel, trail);
        const stage = panel.querySelector('.ft-stage');
        const standalone = panel.closest('.fr-explorer');
        panel.querySelector('.ft-retry')?.remove();
        if (link.dataset.step) {
            if (!trail.length) return;
            const prev = link.dataset.step === 'start' ? trail.splice(0)[0] : trail.pop();
            stage.replaceWith(prev.stage);
            if (standalone) history.replaceState(history.state,'',prev.href);
        } else {
            panel.setAttribute('aria-busy','true');
            try {
                const response = await fetch(link.dataset.branch, {credentials:'same-origin',mode:'same-origin',cache:'no-store'});
                if (!response.ok) throw Error();
                const template = document.createElement('template');
                template.innerHTML = await response.text();
                const next = template.content.querySelector('.ft-browser .ft-stage');
                if (!next?.querySelector('.ft-focus')) throw Error();
                if (trail.length >= 24) trail.splice(1,1);
                trail.push({stage,href:location.href});
                stage.replaceWith(next);
                if (standalone) history.replaceState(history.state,'',link.href);
            } catch {
                const retry = document.createElement('button');
                retry.type = 'button';
                retry.className = 'ft-retry';
                retry.textContent = panel.dataset.retry;
                retry.onclick = () => link.click();
                link.after(retry);
                retry.focus();
                return;
            } finally {
                panel.removeAttribute('aria-busy');
            }
        }
        panel.querySelectorAll('[data-step]').forEach(b=>b.disabled=!trail.length);
        panel.querySelector('.ft-stage').focus({preventScroll:true});
        panel.scrollIntoView({block:'start'});
    });

    const panel = document.querySelector('.ft-browser');
    if (!panel) return;
    if (location.hash === '#tab-tree') window.addEventListener('load', () => panel.scrollIntoView(), {once:true});
    const origin = panel.querySelector('.ft-focus');
    if (origin && document.querySelector('.fr-heading')) origin.href = '#fr-record';
    document.addEventListener('click', event => {
        const tree = event.target.closest('[data-tree-shortcut], a.menu-chart-tree');
        if (!tree || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        tree.closest('dialog')?.close();
        panel.scrollIntoView();
        panel.querySelector('.ft-stage').focus({preventScroll:true});
    });
})();
