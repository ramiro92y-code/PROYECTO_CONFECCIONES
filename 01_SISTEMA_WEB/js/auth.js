// js/auth.js (versión C-02 v3.1 conectada al backend PHP seguro)

/**
 * Escapa texto dinámico antes de insertarlo con innerHTML.
 * Mitiga XSS almacenado/reflejado en las tablas del sistema.
 */
function escapeHtml(valor) {
    return String(valor ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

const loginForm = document.getElementById("loginForm");
const chkRemember = document.getElementById("chkRemember");

if (loginForm) {
    loginForm.addEventListener("submit", async function (event) {
        event.preventDefault();

        const usuarioInput = document.getElementById("usuario");
        const passwordInput = document.getElementById("password");
        const loginError = document.getElementById("loginError");

        const usuario = usuarioInput.value.trim();
        const password = passwordInput.value;
        const btnSubmit = document.getElementById("btnSubmit");

        loginError.textContent = "";
        loginError.style.display = "none";

        if (usuario === "" || password === "") {
            loginError.textContent = "Debe ingresar su usuario y contraseña.";
            loginError.style.display = "block";
            return;
        }

        // Comprobar si se abrió con file:// en vez de servidor HTTP
        if (window.location.protocol === "file:") {
            loginError.innerHTML = "⚠️ Estás abriendo el archivo con doble clic (file://).<br>Debes abrirlo desde tu servidor local (Laragon/XAMPP), por ejemplo: <strong>http://localhost/Proyecto/01_SISTEMA_WEB/login.html</strong>";
            loginError.style.display = "block";
            return;
        }

        if (btnSubmit) {
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = "<span>Verificando credenciales...</span>";
        }

        try {
            const respuesta = await fetch("controllers/AuthController.php?action=login", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ usuario: usuario, password: password })
            });

            const textoRespuesta = await respuesta.text();
            let data;

            try {
                data = JSON.parse(textoRespuesta);
            } catch (errParse) {
                console.error("El servidor devolvió:", textoRespuesta);
                loginError.textContent = "Error del servidor: PHP no devolvió JSON válido.";
                loginError.style.display = "block";
                restaurarBoton();
                return;
            }

            if (respuesta.ok && data.success) {
                // "Recordar usuario" solo guarda el usuario, nunca la contraseña.
                if (chkRemember && chkRemember.checked) {
                    localStorage.setItem("usuario_recordado", usuario);
                } else {
                    localStorage.removeItem("usuario_recordado");
                }
                sessionStorage.setItem("sesionActiva", "true");
                sessionStorage.setItem("usuarioActivo", data.usuario);
                sessionStorage.setItem("rolActivo", data.rol);
                if (data.csrf_token) {
                    sessionStorage.setItem("csrf_token", data.csrf_token);
                }
                localStorage.setItem("usuario_nombre", data.usuario);
                localStorage.setItem("usuario_rol", data.rol);
                window.location.href = "index.html";
            } else {
                loginError.textContent = data.error || "Credenciales incorrectas. Verifique su usuario y contraseña.";
                loginError.style.display = "block";
                restaurarBoton();
            }

        } catch (error) {
            console.error("Error de red/fetch:", error);
            loginError.innerHTML = "Error al conectar con el servidor.<br><small style='color: #64748b;'>Verifique que el servicio esté activo e intente nuevamente.</small>";
            loginError.style.display = "block";
            restaurarBoton();
        }

        function restaurarBoton() {
            if (btnSubmit) {
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = '<span class="btn-text">Ingresar al Sistema</span><span class="btn-arrow">→</span>';
            }
        }
    });

    // Restaurar el usuario recordado (si el usuario marcó la casilla).
    // El campo queda vacío cuando no hay nada guardado.
    const usuarioRecordadoInput = document.getElementById("usuario");
    if (chkRemember && usuarioRecordadoInput) {
        const recordado = localStorage.getItem("usuario_recordado");
        if (recordado) {
            usuarioRecordadoInput.value = recordado;
            chkRemember.checked = true;
        }

        chkRemember.addEventListener("change", function () {
            if (!chkRemember.checked) {
                localStorage.removeItem("usuario_recordado");
            }
        });
    }
}

function prefijoBase() {
    return window.location.pathname.includes("/pagina/") ? "../" : "";
}

/**
 * Obtiene el token CSRF de la sesión activa.
 * La sesión PHP es la fuente de verdad; sessionStorage solo es caché de la pestaña.
 * Si la pestaña no tiene token (p. ej. se abrió después del login), lo pide al servidor.
 */
async function obtenerCsrfTokenCliente() {
    let token = sessionStorage.getItem("csrf_token") || "";
    if (token) return token;

    try {
        const base = prefijoBase();
        const res = await fetch(`${base}controllers/AuthController.php?action=csrf_token`, {
            credentials: "same-origin"
        });
        if (res.ok) {
            const data = await res.json();
            if (data && data.csrf_token) {
                sessionStorage.setItem("csrf_token", data.csrf_token);
                token = data.csrf_token;
            }
        }
    } catch (error) {
        console.warn("No se pudo obtener el token CSRF:", error);
    }

    return token;
}

/**
 * fetch con protección CSRF. Añade X-CSRF-Token en POST, PUT, PATCH y DELETE.
 * Las lecturas GET no requieren token.
 */
async function fetchConCsrf(url, options = {}) {
    const metodo = String(options.method || "GET").toUpperCase();
    const mutadora = ["POST", "PUT", "PATCH", "DELETE"].includes(metodo);
    const opciones = { credentials: "same-origin", ...options };

    if (mutadora) {
        const token = await obtenerCsrfTokenCliente();
        opciones.headers = {
            ...(options.headers || {}),
            "X-CSRF-Token": token
        };
    }

    return fetch(url, opciones);
}

async function protegerPagina() {
    // Al abrir los HTML con doble clic (file://) no existe backend al cual consultar
    if (window.location.protocol === "file:") {
        return;
    }

    const base = prefijoBase();
    let autenticado = null;

    try {
        const res = await fetch(`${base}controllers/AuthController.php?action=check_session`, {
            credentials: "same-origin"
        });
        if (res.ok) {
            const data = await res.json();
            autenticado = !!data.autenticado;
            if (autenticado) {
                sessionStorage.setItem("sesionActiva", "true");
                if (data.usuario && data.usuario.nombre) {
                    sessionStorage.setItem("usuarioActivo", data.usuario.nombre);
                }
                if (data.usuario && data.usuario.rol) {
                    sessionStorage.setItem("rolActivo", data.usuario.rol);
                    // Mantener sincronizado el rol persistido para que la navbar
                    // no dependa del valor guardado durante el login.
                    localStorage.setItem("usuario_rol", data.usuario.rol);
                }
                if (data.csrf_token) {
                    sessionStorage.setItem("csrf_token", data.csrf_token);
                }
                // Avisar a componentes ya renderizados (navbar) para refrescar
                // el rol sin recargar la página.
                document.dispatchEvent(new Event("auth:session-updated"));
            }
        } else if (res.status === 401) {
            autenticado = false;
        }
    } catch (error) {
        console.warn("No se pudo validar la sesión con el servidor:", error);
    }

    if (autenticado === false) {
        sessionStorage.clear();
        // Conservar el usuario recordado; el resto de datos de sesión se descarta.
        localStorage.removeItem("usuario_nombre");
        localStorage.removeItem("usuario_rol");
        window.location.href = `${base}login.html`;
    }
}

function obtenerUsuarioActivo() {
    return sessionStorage.getItem("usuarioActivo") || "Usuario";
}

async function cerrarSesion() {
    const base = prefijoBase();
    try {
        await fetchConCsrf(`${base}controllers/AuthController.php?action=logout`, {
            method: "POST",
            credentials: "same-origin"
        });
    } catch (error) {
        console.warn("No se pudo cerrar la sesión en el servidor:", error);
    }
    sessionStorage.clear();
    // No borrar "usuario_recordado": la casilla "Recordar usuario" debe seguir funcionando.
    localStorage.removeItem("usuario_nombre");
    localStorage.removeItem("usuario_rol");
    window.location.href = `${base}login.html`;
}

// En cualquier página interna, validar la sesión contra el servidor al cargar
if (!loginForm) {
    protegerPagina();
}
