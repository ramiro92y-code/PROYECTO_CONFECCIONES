// js/navbar.js - Barra de Navegación Compartida Unificada y Control de Sesión
(function() {
    document.addEventListener("DOMContentLoaded", () => {
        inyectarBarraNavegacion();
        configurarSesionHeader();
    });

    function inyectarBarraNavegacion() {
        const topbar = document.querySelector(".topbar");
        if (!topbar) return;

        // Evitar duplicados si ya fue inyectada
        if (document.querySelector(".main-navbar")) return;

        // Determinar si estamos en la raíz (index.html) o dentro de /pagina/
        const esPaginaInterna = window.location.pathname.includes("/pagina/");
        const prefix = esPaginaInterna ? "" : "pagina/";
        const prefixHome = esPaginaInterna ? "../" : "";

        // Obtener el nombre del archivo actual para marcar la pestaña activa
        const pathSegments = window.location.pathname.split("/");
        const archivoActual = pathSegments[pathSegments.length - 1] || "index.html";

        const items = [
            { id: "index", label: "📊 Dashboard", href: `${prefixHome}index.html`, file: "index.html" },
            { id: "materia", label: "📦 Materia Prima", href: `${prefix}materia-prima.html`, file: "materia-prima.html" },
            { id: "kardex", label: "📋 Kardex", href: `${prefix}kardex.html`, file: "kardex.html" },
            { id: "proveedores", label: "🏢 Proveedores", href: `${prefix}proveedores.html`, file: "proveedores.html" },
            { id: "productos", label: "👕 Catálogo Prendas", href: `${prefix}productos.html`, file: "productos.html" },
            { id: "produccion", label: "⚡ Producción (MPD/MOD)", href: `${prefix}produccion.html`, file: "produccion.html" },
            { id: "empleados", label: "👥 Mano de Obra", href: `${prefix}empleados.html`, file: "empleados.html" },
            { id: "costos", label: "💰 Costos", href: `${prefix}costos.html`, file: "costos.html" },
            { id: "usuarios", label: "👤 Usuarios", href: `${prefix}usuarios.html`, file: "usuarios.html" }
        ];

        let linksHtml = "";
        items.forEach(item => {
            const esActivo = (archivoActual === item.file || (archivoActual === "" && item.file === "index.html")) ? "active" : "";
            linksHtml += `<a href="${item.href}" class="nav-item ${esActivo}">${item.label}</a>`;
        });

        const nav = document.createElement("nav");
        nav.className = "main-navbar";
        nav.innerHTML = `<div class="nav-container">${linksHtml}</div>`;

        topbar.insertAdjacentElement("afterend", nav);
    }

    function configurarSesionHeader() {
        const usuarioActivo = document.getElementById("usuarioActivo");
        const rolActivo = document.getElementById("rolActivo");
        const btnCerrarSesion = document.getElementById("btnCerrarSesion");

        function actualizarHeaderSesion() {
            const sessionUser = localStorage.getItem("usuario_nombre") || sessionStorage.getItem("usuario_nombre") || "Administrador";
            // Priorizar los valores frescos de la pestaña (actualizados por
            // check_session) sobre el rol persistido durante el login.
            const sessionRol = sessionStorage.getItem("rolActivo")
                || sessionStorage.getItem("usuario_rol")
                || localStorage.getItem("usuario_rol")
                || "Administrador";

            if (usuarioActivo) {
                usuarioActivo.textContent = "Usuario: " + sessionUser;
            }
            if (rolActivo) {
                rolActivo.textContent = "Rol: " + sessionRol;
            }
        }

        actualizarHeaderSesion();
        document.addEventListener("auth:session-updated", actualizarHeaderSesion);

        if (btnCerrarSesion) {
            btnCerrarSesion.addEventListener("click", () => {
                if (confirm("¿Desea cerrar la sesión actual?")) {
                    if (typeof cerrarSesion === "function") {
                        cerrarSesion();
                    } else {
                        const esPaginaInterna = window.location.pathname.includes("/pagina/");
                        window.location.href = esPaginaInterna ? "../login.html" : "login.html";
                    }
                }
            });
        }
    }
})();
