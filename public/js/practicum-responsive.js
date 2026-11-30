/* DOM-only enhancements; no requests, role decisions, or form value changes. */
(() => {
    function boot() {
        if (!document.body.matches('.mp-app') || document.body.dataset.mpResponsiveReady) return;
        document.body.dataset.mpResponsiveReady = 'true';
        const floating = new Map();
        const selector = '.ta-options,.mp-pagination-options,.mp-filter-select-options';
        let queued = false;
        let activeDialog = null, dialogOrigin = null;
        const targets = root => [...root.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]):not([type="hidden"]),select:not([disabled]),textarea:not([disabled]),[tabindex="0"]')]
            .filter(el => !el.closest('[inert]') && el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
        function dialogs() {
            const visible = [...document.querySelectorAll('[role="dialog"][aria-modal="true"]')]
                .filter(el => !el.closest('[inert]') && el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
            const next = visible.at(-1) || null;
            if (next === activeDialog) return;
            if (activeDialog && !next && (activeDialog.contains(document.activeElement) || document.activeElement === document.body)) dialogOrigin?.focus({preventScroll:true});
            if (next) {
                dialogOrigin = document.activeElement;
                if (!next.hasAttribute('tabindex')) next.setAttribute('tabindex','-1');
                if (!next.contains(document.activeElement)) (targets(next)[0] || next).focus({preventScroll:true});
            }
            activeDialog = next;
        }
        function tables() {
            document.querySelectorAll('.mp-box-body table,[role="dialog"] table,.mp-schedule-modal table').forEach(table => {
                if (table.closest('table') !== table || table.closest('.mp-calendar-scroll,[role="grid"]')) return;
                let wrap = table.parentElement;
                if (!wrap.matches('.mp-table-wrap,.mp-data-scroll,.mobile-table-scroll,.mp-responsive-table-scroll')
                    && !(wrap.children.length === 1 && ['auto','scroll'].includes(getComputedStyle(wrap).overflowX))) {
                    wrap = document.createElement('div');
                    wrap.className = 'mp-responsive-table-scroll';
                    table.before(wrap);wrap.append(table);
                }
                if (!wrap.hasAttribute('data-mp-table-scroll')) {
                    wrap.dataset.mpTableScroll = '';
                    if (!wrap.hasAttribute('tabindex')) wrap.tabIndex = 0;
                    if (!wrap.hasAttribute('role')) wrap.setAttribute('role','region');
                    if (!wrap.hasAttribute('aria-label') && !wrap.hasAttribute('aria-labelledby')) wrap.setAttribute('aria-label','Tabel praktikum, geser untuk melihat kolom lainnya');
                }
            });
        }
        function positionOptions(panel) {
            const trigger = panel.parentElement?.querySelector('.ta-select,.mp-pagination-select,.mp-filter-select-trigger');
            if (!trigger) return;
            const visible = getComputedStyle(panel).display !== 'none' && trigger.getClientRects().length > 0;
            if (!visible) {
                if (floating.has(panel)) {
                    const previous = floating.get(panel);
                    for (const [property,value] of Object.entries(previous)) panel.style[property] = value;
                    panel.removeAttribute('data-mp-floating-options');floating.delete(panel);
                }
                return;
            }
            if (!floating.has(panel)) {
                const previous = {};
                for (const property of ['left','right','top','bottom','width','maxHeight']) previous[property] = panel.style[property];
                floating.set(panel,previous);panel.dataset.mpFloatingOptions = '';
            }
            const viewport = window.visualViewport;
            const leftEdge = viewport?.offsetLeft || 0, topEdge = viewport?.offsetTop || 0;
            const width = viewport?.width || window.innerWidth, height = viewport?.height || window.innerHeight;
            const rect = trigger.getBoundingClientRect(), gap = 6, padding = 12;
            const below = Math.min(height - 2 * padding,Math.max(0,topEdge + height - padding - rect.bottom - gap));
            const above = Math.min(height - 2 * padding,Math.max(0,rect.top - topEdge - padding - gap));
            const up = above > below && below < Math.min(240,panel.scrollHeight);
            const available = Math.min(320,up ? above : below);
            const panelWidth = Math.min(Math.max(rect.width,80),Math.max(0,width - 2 * padding));
            let left = Math.max(leftEdge + padding,Math.min(rect.left,leftEdge + width - padding - panelWidth));
            let top = up ? rect.top - gap - Math.min(available,panel.scrollHeight) : rect.bottom + gap;
            top = Math.max(topEdge + padding,Math.min(top,topEdge + height - padding - Math.min(available,panel.scrollHeight)));
            // Fixed children of a transformed ancestor use that ancestor as their containing block.
            for (let ancestor = panel.parentElement; ancestor && ancestor !== document.body; ancestor = ancestor.parentElement) {
                const style = getComputedStyle(ancestor);
                if (style.transform !== 'none' || style.perspective !== 'none' || style.filter !== 'none') {
                    const bounds = ancestor.getBoundingClientRect();left -= bounds.left + ancestor.clientLeft;top -= bounds.top + ancestor.clientTop;break;
                }
            }
            const next = {left:left+'px',right:'auto',top:top+'px',bottom:'auto',width:panelWidth+'px',maxHeight:available+'px'};
            for (const [property,value] of Object.entries(next)) if (panel.style[property] !== value) panel.style[property] = value;
        }
        const positionedTabs = new WeakMap();
        function activeTabs() {
            document.querySelectorAll('[data-practicum-tabs]').forEach(nav => {
                const active = [...nav.querySelectorAll('a')].find(link => parseFloat(getComputedStyle(link).borderBottomWidth) > 0 && getComputedStyle(link).borderBottomStyle !== 'none');
                if (!active || !nav.clientWidth) return;
                const signature = `${nav.clientWidth}:${nav.scrollWidth}:${active.offsetWidth}:${window.innerWidth}`;
                const previous = positionedTabs.get(nav);
                if (previous?.active === active && previous.signature === signature) return;
                positionedTabs.set(nav,{active,signature});
                nav.querySelectorAll('a').forEach(link => { if (link === active) link.setAttribute('aria-current','page'); else link.removeAttribute('aria-current'); });
                if (window.innerWidth < 1200) {
                    const container = nav.getBoundingClientRect(), item = active.getBoundingClientRect();
                    nav.scrollLeft += item.left - container.left - (container.width - item.width) / 2;
                }
            });
        }
        function notificationHeight() {
            document.querySelectorAll('.mp-notification-list').forEach(list => {
                if (window.innerWidth >= 768) { if (list.style.getPropertyValue('--mp-notification-peek')) list.style.removeProperty('--mp-notification-peek'); return; }
                const entries = [...list.querySelectorAll('.mp-notification-entry')].filter(entry => entry.getClientRects().length);
                if (!entries.length) return;
                const height = entries.slice(0,3).reduce((total,entry,index) => total + entry.getBoundingClientRect().height * (index === 2 ? .5 : 1),0);
                const value = `${height}px`;
                if (height > 0 && list.style.getPropertyValue('--mp-notification-peek') !== value) list.style.setProperty('--mp-notification-peek',value);
            });
        }
        function refresh() {
            queued = false;tables();dialogs();activeTabs();notificationHeight();
            document.querySelectorAll(selector).forEach(positionOptions);
            for (const panel of floating.keys()) if (!panel.isConnected) floating.delete(panel);
        }
        function schedule() { if (!queued) { queued = true;requestAnimationFrame(refresh); } }
        new MutationObserver(schedule).observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['style','hidden','class']});
        window.addEventListener('resize',schedule);
        window.addEventListener('scroll',schedule,true);
        window.visualViewport?.addEventListener('resize',schedule);
        window.visualViewport?.addEventListener('scroll',schedule);
        document.addEventListener('keydown',event => {
            if (event.key !== 'Tab' || event.defaultPrevented) return;
            if (activeDialog) {
                const items = targets(activeDialog), first = items[0] || activeDialog, last = items.at(-1) || activeDialog;
                if (event.shiftKey && (document.activeElement === first || !activeDialog.contains(document.activeElement))) { event.preventDefault();last.focus(); }
                else if (!event.shiftKey && (document.activeElement === last || !activeDialog.contains(document.activeElement))) { event.preventDefault();first.focus(); }
                return;
            }
            if (window.innerWidth >= 768) return;
            const shell = document.querySelector('.mp-shell.mp-sidebar-open');
            const sidebar = shell?.querySelector('.mp-sidebar');
            if (!sidebar || getComputedStyle(sidebar).display === 'none') return;
            const items = targets(sidebar), first = items[0], last = items.at(-1);
            if (!first) return;
            if (event.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) { event.preventDefault();last.focus(); }
            else if (!event.shiftKey && (document.activeElement === last || !sidebar.contains(document.activeElement))) { event.preventDefault();first.focus(); }
        });
        refresh();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',boot,{once:true});else boot();
})();
