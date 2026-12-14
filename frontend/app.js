/*utilidades compartidas:sesion,roles,llamadas a la API,barra de navegacion,avisos */
(function () {
    // Tema claro/oscuro (se aplica enseguida para evitar el parpadeo)
    try { document.documentElement.setAttribute('data-bs-theme', localStorage.getItem('theme') || 'light'); } catch (e) {}
})();

const UCH = (() => {
    const TOKEN_KEY = 'access_token';
    const token = () => localStorage.getItem(TOKEN_KEY);

    //el token es "payloadBase64.firma" aca solo se LEE el payload para mostrar la interfaz segun el rol;
    //la seguridad real la aplica cada servicio en el servidor.
    function decode(t) {
        try { return JSON.parse(atob((t || '').split('.')[0])); } catch (e) { return null; }
    }
    function user() {
        const p = decode(token());
        if (!p || (p.exp && p.exp < Date.now() / 1000)) return null;
        return { username: p.username, nombre: p.nombre || p.username, rol: p.rol === 'admin' ? 'admin' : 'usuario' };
    }
    function logout() {
        localStorage.removeItem(TOKEN_KEY);
        window.location.href = 'login.html';
    }
    function requireLogin() {
        const u = user();
        if (!u) { logout(); return null; }
        return u;
    }
    function requireAdmin() {
        const u = requireLogin();
        if (u && u.rol !== 'admin') { window.location.href = 'index.html?denegado=1'; return null; }
        return u;
    }

    async function api(path, opts = {}) {
        const headers = { Authorization: 'Bearer ' + token() };
        if (opts.body !== undefined) headers['Content-Type'] = 'application/json';
        const res = await fetch(path, {
            method: opts.method || 'GET',
            headers,
            body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
        });
        if (res.status === 401) { logout(); throw new Error('Sesión expirada'); }
        let data;
        try { data = await res.json(); } catch (e) { throw new Error('Respuesta inválida del servidor (HTTP ' + res.status + ')'); }
        if (data.status !== 'success') {
            const err = new Error(data.message || 'Error inesperado');
            err.status = res.status;
            throw err;
        }
        return data;
    }

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const money = (n) => '$' + Number(n || 0).toLocaleString('es-AR', { maximumFractionDigits: 0 });

    // Emoji + color de cada producto (la base de datos no guarda imágenes)
    function visual(p) {
        const n = (p.nombre || '').toLowerCase();
        const map = [
            [/mochila|bolso|morral/, '🎒'], [/cuaderno|libreta|agenda|libro/, '📓'],
            [/camiseta|remera|camisa/, '👕'], [/buzo|campera|hoodie|abrigo|sweater/, '🧥'],
            [/taza|vaso|termo|botella|mate/, '☕'], [/gorra|gorro/, '🧢'],
            [/lapicera|birome|l[aá]piz|bol[ií]grafo/, '✏️'], [/auricular|parlante/, '🎧'],
            [/pendrive|usb|cable|mouse|teclado|notebook|laptop/, '💻'], [/llavero|sticker|calco|pin\b/, '🏷️'],
        ];
        const hit = map.find(([re]) => re.test(n));
        const h = ((Number(p.id) || 1) * 47) % 360;
        return {
            emoji: hit ? hit[1] : '🎓',
            bg: `linear-gradient(135deg, hsl(${h} 75% 62%), hsl(${(h + 40) % 360} 70% 45%))`,
        };
    }

    // avisos
    function toast(msg, type = 'success') {
        let box = document.getElementById('toastBox');
        if (!box) {
            box = document.createElement('div');
            box.id = 'toastBox';
            box.className = 'toast-container position-fixed top-0 end-0 p-3';
            document.body.appendChild(box);
        }
        const icon = { success: 'check-circle-fill', danger: 'exclamation-triangle-fill', warning: 'exclamation-circle-fill', info: 'info-circle-fill' }[type] || 'info-circle-fill';
        const el = document.createElement('div');
        el.className = `toast align-items-center text-bg-${type} border-0`;
        el.setAttribute('role', 'alert');
        el.innerHTML = `<div class="d-flex"><div class="toast-body"><i class="bi bi-${icon} me-2"></i>${esc(msg)}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
        box.appendChild(el);
        const t = new bootstrap.Toast(el, { delay: type === 'danger' ? 6000 : 3500 });
        el.addEventListener('hidden.bs.toast', () => el.remove());
        t.show();
    }

    // tema 
    function toggleTheme() {
        const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-bs-theme', next);
        try { localStorage.setItem('theme', next); } catch (e) {}
        const i = document.querySelector('#themeBtn i');
        if (i) i.className = 'bi ' + (next === 'dark' ? 'bi-sun' : 'bi-moon-stars');
    }

    // barra de navegacion segun el rol 
    function navbar(active, opts = {}) {
        const u = user();
        if (!u) return;
        const admin = u.rol === 'admin';
        const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        const links = [
            ['tienda', 'index.html', 'bi-shop', 'Tienda'],
            ['pedidos', 'pedidos.html', 'bi-receipt', admin ? 'Pedidos' : 'Mis pedidos'],
        ];
        if (admin) links.push(['admin', 'admin.html', 'bi-speedometer2', 'Administración']);

        document.getElementById('navbar').innerHTML = `
        <nav class="navbar navbar-expand-lg app-navbar sticky-top">
          <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="index.html">
              <span class="brand-mark"><i class="bi bi-mortarboard-fill"></i></span> Universidad Store
            </a>
            ${opts.cart ? `<button class="btn btn-sm btn-primary position-relative ms-auto me-3 d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#cartCanvas">
                  <i class="bi bi-cart3 me-1"></i> Carrito
                  <span class="cart-count position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">0</span>
                </button>` : ''}
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMain" aria-label="Menú">
              <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navMain">
              <ul class="navbar-nav me-auto gap-lg-1 mt-2 mt-lg-0">
                ${links.map(([k, href, ic, label]) => `
                  <li class="nav-item"><a class="nav-link ${k === active ? 'active' : ''}" href="${href}"><i class="bi ${ic} me-1"></i>${label}</a></li>`).join('')}
              </ul>
              <div class="d-flex align-items-center gap-2 mt-2 mt-lg-0">
                <button id="themeBtn" class="btn btn-sm btn-outline-secondary border-0" type="button" title="Cambiar tema" onclick="UCH.toggleTheme()">
                  <i class="bi ${dark ? 'bi-sun' : 'bi-moon-stars'}"></i>
                </button>
                ${opts.cart ? `<button class="btn btn-sm btn-primary position-relative d-none d-lg-inline-block" type="button" data-bs-toggle="offcanvas" data-bs-target="#cartCanvas">
                  <i class="bi bi-cart3 me-1"></i> Carrito
                  <span class="cart-count position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">0</span>
                </button>` : ''}
                <div class="dropdown">
                  <button class="btn btn-sm d-flex align-items-center gap-2 border-0" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="avatar">${esc(u.nombre.charAt(0))}</span>
                    <span class="text-start d-none d-md-block lh-1">
                      <span class="d-block fw-semibold small">${esc(u.nombre)}</span>
                      <span class="badge ${admin ? 'text-bg-danger' : 'text-bg-secondary'}">${admin ? 'Administrador' : 'Usuario'}</span>
                    </span>
                  </button>
                  <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li><a class="dropdown-item" href="perfil.html"><i class="bi bi-person-gear me-2"></i>Mi cuenta</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><button class="dropdown-item text-danger" type="button" onclick="UCH.logout()"><i class="bi bi-box-arrow-right me-2"></i>Cerrar sesión</button></li>
                  </ul>
                </div>
              </div>
            </div>
          </div>
        </nav>`;
    }

    return { token, user, logout, requireLogin, requireAdmin, api, esc, money, visual, toast, toggleTheme, navbar };
})();
