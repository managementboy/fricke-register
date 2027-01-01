(() => {
    const trails = new WeakMap();
    async function readStage(url) {
        const response = await fetch(url, {credentials:'same-origin',mode:'same-origin',cache:'no-store'});
        if (!response.ok) throw Error();
        const template = document.createElement('template');
        template.innerHTML = await response.text();
        const next = template.content.querySelector('.ft-browser .ft-stage');
        if (!next?.querySelector('.ft-focus')) throw Error();
        return next;
    }

    function childList(stage) {
        const unique = new Map();
        for (const row of stage.querySelectorAll(':scope > .ft-unions > .ft-unit > .ft-children > .ft-child')) {
            const key = row.querySelector('.ft-person').dataset.branch;
            if (!unique.has(key)) unique.set(key, row.cloneNode(true));
        }
        if (!unique.size) throw Error();
        return [...unique.values()];
    }

    function openChildren(button) {
        const panel = button.closest('.ft-browser');
        const dialog = panel.querySelector('.ft-drawer');
        const list = dialog.querySelector('.ft-scroll');
        const title = dialog.querySelector('h3');
        const back = dialog.querySelector('.ft-return');
        const position = dialog.querySelector('.ft-position');
        const stack = [];
        let current;
        let request = 0;

        function updatePosition() {
            const rows = list.querySelectorAll('.ft-child');
            const bounds = list.getBoundingClientRect();
            let first = 0, last = 0;
            rows.forEach((row,index) => {
                const rect = row.getBoundingClientRect();
                if (rect.bottom <= bounds.top + 8 || rect.top >= bounds.bottom - 8) return;
                first ||= index + 1;
                last = index + 1;
            });
            position.textContent = last && (first > 1 || last < rows.length)
                ? (first === last ? first : first + '–' + last) + ' / ' + rows.length : '';
        }

        function show(level) {
            current = level;
            back.disabled = !stack.length;
            title.textContent = level.button.dataset.title;
            list.replaceChildren(...level.rows);
            list.scrollTop = level.offset || 0;
            list.removeAttribute('aria-busy');
            updatePosition();
            (level.focus || list).focus({preventScroll:true});
        }

        async function descend(trigger) {
            const token = ++request;
            if (current) {
                stack.push({...current,offset:list.scrollTop,focus:trigger});
                current = null;
            }
            back.disabled = !stack.length;
            title.textContent = trigger.dataset.title;
            position.textContent = '';
            list.textContent = '…';
            list.setAttribute('aria-busy','true');
            try {
                const url = trigger.dataset.children;
                const stage = url ? await readStage(url) : panel.querySelector('.ft-stage');
                if (token !== request || !dialog.open) return;
                show({button:trigger,rows:childList(stage)});
            } catch {
                if (token !== request || !dialog.open) return;
                list.removeAttribute('aria-busy');
                position.textContent = '';
                const retry = document.createElement('button');
                retry.type = 'button';
                retry.textContent = panel.dataset.retry;
                retry.onclick = () => descend(trigger);
                list.replaceChildren(retry);
                retry.focus();
            }
        }
        back.onclick = () => {
            if (!stack.length) return;
            ++request;
            show(stack.pop());
        };
        dialog.querySelector('.ft-close').onclick = () => dialog.close();
        dialog.onclose = () => {
            ++request;
            list.replaceChildren();
            observer.disconnect();
            list.onscroll = back.onclick = dialog.onclick = dialog.onclose = null;
        };
        dialog.onclick = event => {
            const next = event.target.closest('.ft-down');
            if (next) descend(next);
        };
        const observer = new ResizeObserver(updatePosition);
        observer.observe(list);
        list.onscroll = updatePosition;
        dialog.showModal();
        descend(button);
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest('.ft-stage .ft-down');
        if (trigger) openChildren(trigger);
    });

    const groups = new WeakMap();
    let serial = 0;
    document.addEventListener('click', async event => {
        const button = event.target.closest('.ft-up');
        if (!button || button.hasAttribute('aria-busy')) return;
        const tier = button.closest('.ft-tier');
        const index = [...button.parentElement.children].indexOf(button);
        const person = tier.querySelector(':scope > .ft-parents').children[index];
        const host = tier.querySelector(':scope > .ft-expanded');
        let group = groups.get(button);
        if (!group) {
            button.dataset.label ||= button.textContent;
            button.setAttribute('aria-busy','true');
            try {
                const stage = await readStage(person.dataset.branch);
                const row = stage.querySelector('.ft-ancestry');
                if (!row?.querySelector('.ft-parents') || !button.isConnected) throw Error();
                group = document.createElement('section');
                group.id = 'ft-branch-' + ++serial;
                group.className = 'ft-expanded-group';
                group.dataset.side = button.parentElement.children.length === 1 ? 'center' : index ? 'right' : 'left';
                button.textContent = button.dataset.label;
                const title = document.createElement('button');
                title.type = 'button';
                title.className = 'ft-fold';
                title.textContent = row.dataset.above + ' ' + button.dataset.name;
                title.setAttribute('aria-label',row.dataset.fold + ' · ' + title.textContent);
                title.onclick = () => {button.click(); button.focus({preventScroll:true});};
                group.append(title,row);
                group.querySelectorAll('.ft-parents img').forEach(image=>image.loading='eager');
                group.hidden = true;
                host.append(group);
                groups.set(button,group);
                button.setAttribute('aria-controls',group.id);
            } catch {
                button.textContent = button.closest('.ft-browser').dataset.retry;
                return;
            } finally {
                button.removeAttribute('aria-busy');
            }
        }
        group.hidden = !group.hidden;
        button.setAttribute('aria-expanded',String(!group.hidden));
        const target = group.hidden ? button : group;
        if (!group.hidden && event.detail === 0) group.querySelector('.ft-fold').focus({preventScroll:true});
        target.scrollIntoView({block:'start',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
    });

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
                const next = await readStage(link.dataset.branch);
                if (trail.length >= 24) trail.splice(1,1);
                trail.push({stage,href:location.href});
                link.closest('dialog')?.close();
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
