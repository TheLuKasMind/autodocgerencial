/* ============================================================
   AutoDoc — Componentes padrão (carregado em TODAS as telas via navbarUser.php)

   1) AdSearch  — Modal de pesquisa em lista (padrão único do sistema)
   ------------------------------------------------------------------
   AdSearch.open({
       title:    'Selecionar Cliente',          // título
       subtitle: 'Digite nome, CPF/CNPJ...',     // opcional
       icon:     'fa-user',                      // ícone Font Awesome (opcional)
       placeholder: 'Buscar cliente...',         // opcional
       items:    [ {...}, {...} ],               // lista local  — OU —
       source:   async (termo) => [ ... ],       // busca remota (ajax); recebe o termo digitado
       columns:  [                               // colunas exibidas
           { key: 'Nome', label: 'Nome', main: true },
           { key: 'Documento', label: 'CPF/CNPJ', width: '160px' },
           { key: 'Valor', label: 'Valor', align: 'right', render: (v, item) => 'R$ ' + v }
       ],
       searchKeys: ['Nome','Documento'],         // campos usados no filtro local (padrão: todas as colunas)
       onSelect: (item) => { ... },              // ao escolher (clique / Enter)
       allowClear: true, onClear: () => {...},   // botão "Limpar seleção" (opcional)
       createLabel: 'Novo cliente', onCreate: (termo) => {...}  // botão "Novo" (opcional)
   });
   Teclado: ↑ ↓ navegam, Enter seleciona, Esc fecha.

   2) AdConfirm — Modal de confirmação padrão
   ------------------------------------------------------------------
   AdConfirm.open({
       title: 'Excluir lançamento?', message: 'Esta ação não pode ser desfeita.',
       details: [['Descrição','Aluguel'], ['Valor','R$ 100,00']],   // opcional
       confirmText: 'Excluir', variant: 'danger' | 'accent',
       onConfirm: () => { ... }
   });

   3) AdModal — abre/fecha qualquer .modal-backdrop pelo id (centralizado)
   ------------------------------------------------------------------
   AdModal.open('idDoBackdrop'); AdModal.close('idDoBackdrop');
   ============================================================ */
(function (w, d) {
    'use strict';
    if (w.AdSearch) return;

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function norm(s) {
        return String(s == null ? '' : s).toLowerCase()
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }
    function highlight(text, term) {
        var raw = String(text == null ? '' : text);
        if (!term) return esc(raw);
        var n = norm(raw), t = norm(term), i = n.indexOf(t);
        if (i < 0) return esc(raw);
        return esc(raw.slice(0, i)) + '<mark>' + esc(raw.slice(i, i + t.length)) + '</mark>' + esc(raw.slice(i + t.length));
    }
    function initials(s) {
        var p = String(s || '?').trim().split(/\s+/);
        return ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase();
    }

    /* ── estrutura única do modal de pesquisa ── */
    var root, box, elTitle, elSub, elIcon, elInput, elHead, elBody, elCount, elClear, elCreate, elLoading;
    var state = null, rows = [], active = -1, timer = null, reqId = 0;

    function build() {
        if (root) return;
        root = d.createElement('div');
        root.className = 'ad-search-backdrop';
        root.innerHTML =
            '<div class="ad-search-box" role="dialog" aria-modal="true">' +
              '<div class="ad-search-header">' +
                '<div class="ad-search-icon"><i class="fa-solid fa-magnifying-glass"></i></div>' +
                '<div class="ad-search-titles"><div class="ad-search-title"></div><div class="ad-search-sub"></div></div>' +
                '<button type="button" class="ad-search-close" title="Fechar (Esc)"><i class="fa-solid fa-xmark"></i></button>' +
              '</div>' +
              '<div class="ad-search-input-wrap">' +
                '<i class="fa-solid fa-magnifying-glass"></i>' +
                '<input type="text" class="ad-search-input" autocomplete="off" spellcheck="false">' +
                '<span class="ad-search-loading"><i class="fa-solid fa-circle-notch fa-spin"></i></span>' +
                '<kbd>Esc</kbd>' +
              '</div>' +
              '<div class="ad-search-results">' +
                '<table class="ad-search-table"><thead></thead><tbody></tbody></table>' +
              '</div>' +
              '<div class="ad-search-footer">' +
                '<span class="ad-search-count"></span>' +
                '<span class="ad-search-keys"><kbd>↑</kbd><kbd>↓</kbd> navegar <kbd>Enter</kbd> selecionar</span>' +
                '<div class="ad-search-actions">' +
                  '<button type="button" class="btn btn-outline btn-sm ad-search-clear"><i class="fa-solid fa-eraser"></i> Limpar seleção</button>' +
                  '<button type="button" class="btn btn-accent btn-sm ad-search-create"><i class="fa-solid fa-plus"></i> <span>Novo</span></button>' +
                  '<button type="button" class="btn btn-outline btn-sm ad-search-cancel">Cancelar</button>' +
                '</div>' +
              '</div>' +
            '</div>';
        d.body.appendChild(root);
        box = root.querySelector('.ad-search-box');
        elTitle = root.querySelector('.ad-search-title');
        elSub = root.querySelector('.ad-search-sub');
        elIcon = root.querySelector('.ad-search-icon i');
        elInput = root.querySelector('.ad-search-input');
        elHead = root.querySelector('thead');
        elBody = root.querySelector('tbody');
        elCount = root.querySelector('.ad-search-count');
        elClear = root.querySelector('.ad-search-clear');
        elCreate = root.querySelector('.ad-search-create');
        elLoading = root.querySelector('.ad-search-loading');

        root.addEventListener('mousedown', function (e) { if (e.target === root) close(); });
        root.querySelector('.ad-search-close').onclick = close;
        root.querySelector('.ad-search-cancel').onclick = close;
        elClear.onclick = function () { var s = state; close(); if (s && s.onClear) s.onClear(); };
        elCreate.onclick = function () { var s = state, t = elInput.value; close(); if (s && s.onCreate) s.onCreate(t); };
        elInput.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(load, state && state.source ? 250 : 0);
        });
        elInput.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
            else if (e.key === 'Enter') { e.preventDefault(); if (active >= 0) pick(active); }
            else if (e.key === 'Escape') { e.preventDefault(); close(); }
        });
        d.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && root.classList.contains('open')) close();
        });
        elBody.addEventListener('click', function (e) {
            var tr = e.target.closest('tr[data-i]');
            if (tr) pick(+tr.getAttribute('data-i'));
        });
        elBody.addEventListener('mousemove', function (e) {
            var tr = e.target.closest('tr[data-i]');
            if (tr) setActive(+tr.getAttribute('data-i'), false);
        });
    }

    function columnsOf(s, list) {
        if (s.columns && s.columns.length) return s.columns;
        var first = list[0] || {};
        return Object.keys(first).slice(0, 3).map(function (k, i) { return { key: k, label: k, main: i === 0 }; });
    }

    function render(list, term) {
        var s = state, cols = columnsOf(s, list);
        rows = list;
        elHead.innerHTML = '<tr>' + cols.map(function (c) {
            return '<th style="' + (c.width ? 'width:' + c.width + ';' : '') + (c.align ? 'text-align:' + c.align : '') + '">' + esc(c.label || '') + '</th>';
        }).join('') + '</tr>';
        if (!list.length) {
            elBody.innerHTML = '<tr class="ad-search-empty"><td colspan="' + cols.length + '">' +
                '<i class="fa-regular fa-folder-open"></i><div>Nenhum registro encontrado' + (term ? ' para “<b>' + esc(term) + '</b>”' : '') + '</div></td></tr>';
            elCount.textContent = '0 registros';
            active = -1;
            return;
        }
        var max = s.limit || 300, shown = list.slice(0, max);
        elBody.innerHTML = shown.map(function (item, i) {
            return '<tr data-i="' + i + '">' + cols.map(function (c, ci) {
                var v = item[c.key];
                var html = c.render ? c.render(v, item) : highlight(v, term);
                if (c.main || (ci === 0 && !cols.some(function (x) { return x.main; }))) {
                    var sub = s.subKey ? '<div class="ad-search-cell-sub">' + highlight(item[s.subKey], term) + '</div>' : '';
                    html = '<div class="ad-search-main">' + (s.avatar === false ? '' : '<span class="ad-search-avatar">' + esc(initials(v)) + '</span>') +
                        '<div><div class="ad-search-cell-main">' + html + '</div>' + sub + '</div></div>';
                }
                return '<td style="' + (c.align ? 'text-align:' + c.align : '') + '">' + html + '</td>';
            }).join('') + '</tr>';
        }).join('');
        elCount.textContent = list.length + (list.length === 1 ? ' registro' : ' registros') + (list.length > max ? ' (exibindo ' + max + ')' : '');
        setActive(0, true);
    }

    function load() {
        if (!state) return;
        var term = elInput.value.trim();
        if (state.source) {
            var my = ++reqId;
            elLoading.style.visibility = 'visible';
            Promise.resolve(state.source(term)).then(function (list) {
                if (my !== reqId || !state) return;
                elLoading.style.visibility = 'hidden';
                render(Array.isArray(list) ? list : [], term);
            }).catch(function () {
                if (my !== reqId) return;
                elLoading.style.visibility = 'hidden';
                render([], term);
            });
            return;
        }
        var keys = state.searchKeys || columnsOf(state, state.items || []).map(function (c) { return c.key; });
        if (state.subKey) keys = keys.concat([state.subKey]);
        var t = norm(term);
        var list = (state.items || []).filter(function (it) {
            if (!t) return true;
            return keys.some(function (k) { return norm(it[k]).indexOf(t) >= 0; });
        });
        render(list, term);
    }

    function setActive(i, scroll) {
        var trs = elBody.querySelectorAll('tr[data-i]');
        if (!trs.length) { active = -1; return; }
        if (i < 0) i = 0; if (i >= trs.length) i = trs.length - 1;
        if (trs[active]) trs[active].classList.remove('active');
        active = i;
        trs[i].classList.add('active');
        if (scroll) trs[i].scrollIntoView({ block: 'nearest' });
    }
    function move(dir) { setActive(active + dir, true); }
    function pick(i) {
        var item = rows[i], s = state;
        if (!item) return;
        close();
        if (s && s.onSelect) s.onSelect(item);
    }

    function open(opts) {
        build();
        state = opts || {};
        elTitle.textContent = state.title || 'Pesquisar';
        elSub.textContent = state.subtitle || 'Digite para filtrar a lista';
        elIcon.className = 'fa-solid ' + (state.icon || 'fa-magnifying-glass');
        elInput.placeholder = state.placeholder || 'Digite para pesquisar...';
        elInput.value = state.initial || '';
        elClear.style.display = state.allowClear ? '' : 'none';
        elCreate.style.display = state.onCreate ? '' : 'none';
        elCreate.querySelector('span').textContent = state.createLabel || 'Novo';
        box.style.maxWidth = state.width || '';
        elLoading.style.visibility = 'hidden';
        root.classList.add('open');
        d.body.classList.add('ad-modal-open');
        load();
        setTimeout(function () { elInput.focus(); elInput.select(); }, 30);
    }
    function close() {
        if (!root) return;
        root.classList.remove('open');
        d.body.classList.remove('ad-modal-open');
        state = null; reqId++;
    }

    w.AdSearch = { open: open, close: close, highlight: highlight, esc: esc };

    /* ── Confirmação ── */
    var cRoot;
    function confirmOpen(o) {
        o = o || {};
        if (!cRoot) {
            cRoot = d.createElement('div');
            cRoot.className = 'ad-confirm-backdrop';
            d.body.appendChild(cRoot);
            cRoot.addEventListener('mousedown', function (e) { if (e.target === cRoot) confirmClose(); });
            d.addEventListener('keydown', function (e) { if (e.key === 'Escape' && cRoot.classList.contains('open')) confirmClose(); });
        }
        var variant = o.variant || 'danger';
        var det = (o.details || []).map(function (r) {
            return '<div class="ad-confirm-row"><span>' + esc(r[0]) + '</span><strong>' + esc(r[1]) + '</strong></div>';
        }).join('');
        cRoot.innerHTML =
            '<div class="ad-confirm-box ' + variant + '" role="alertdialog" aria-modal="true">' +
              '<div class="ad-confirm-icon"><i class="fa-solid ' + (o.icon || (variant === 'danger' ? 'fa-trash-can' : 'fa-circle-question')) + '"></i></div>' +
              '<h3 class="ad-confirm-title">' + esc(o.title || 'Confirmar ação?') + '</h3>' +
              '<p class="ad-confirm-msg">' + esc(o.message || 'Deseja realmente continuar?') + '</p>' +
              (det ? '<div class="ad-confirm-details">' + det + '</div>' : '') +
              '<div class="ad-confirm-actions">' +
                '<button type="button" class="btn btn-outline" data-act="no">' + esc(o.cancelText || 'Cancelar') + '</button>' +
                '<button type="button" class="btn ' + (variant === 'danger' ? 'btn-danger' : 'btn-accent') + '" data-act="yes"><i class="fa-solid ' + (variant === 'danger' ? 'fa-trash-can' : 'fa-check') + '"></i> ' + esc(o.confirmText || 'Confirmar') + '</button>' +
              '</div>' +
            '</div>';
        cRoot.querySelector('[data-act=no]').onclick = function () { confirmClose(); if (o.onCancel) o.onCancel(); };
        cRoot.querySelector('[data-act=yes]').onclick = function () { confirmClose(); if (o.onConfirm) o.onConfirm(); };
        cRoot.classList.add('open');
        setTimeout(function () { cRoot.querySelector('[data-act=no]').focus(); }, 30);
    }
    function confirmClose() { if (cRoot) cRoot.classList.remove('open'); }
    w.AdConfirm = { open: confirmOpen, close: confirmClose };

    /* ── Modal genérico (.modal-backdrop) ── */
    w.AdModal = {
        open: function (id) {
            var el = d.getElementById(id); if (!el) return;
            el.classList.add('show'); el.style.display = 'flex'; d.body.classList.add('ad-modal-open');
            if (!el.dataset.adFora) {   // clicar fora da caixa (no fundo escuro) fecha o modal
                el.dataset.adFora = '1';
                var inicioFora = false;  // só fecha se o clique começou E terminou no fundo (evita fechar ao arrastar seleção de texto)
                el.addEventListener('mousedown', function (e) { inicioFora = (e.target === el); });
                el.addEventListener('click', function (e) { if (e.target === el && inicioFora && el.dataset.fecharFora !== '0') w.AdModal.close(id); inicioFora = false; });
            }
        },
        close: function (id) { var el = d.getElementById(id); if (el) { el.classList.remove('show'); el.style.display = 'none'; d.body.classList.remove('ad-modal-open'); } }
    };
    // Esc fecha o modal aberto
    d.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var abertos = d.querySelectorAll('.modal-backdrop.show');
        if (abertos.length) { var ult = abertos[abertos.length - 1]; if (ult.id && ult.dataset.fecharFora !== '0') w.AdModal.close(ult.id); }
    });
})(window, document);
