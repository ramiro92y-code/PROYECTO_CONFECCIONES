// js/usuarios.js - Administración de Cuentas, Permisos y Roles

const API_URL = "../controllers/UsuarioController.php";

// Elementos del DOM
const tablaUsuariosBody = document.getElementById("tablaUsuariosBody");
const mensajeVacioUsuarios = document.getElementById("mensajeVacioUsuarios");
const contadorUsuarios = document.getElementById("contadorUsuarios");
const buscarUsuario = document.getElementById("buscarUsuario");
const btnNuevoUsuario = document.getElementById("btnNuevoUsuario");
const btnCancelarUsuario = document.getElementById("btnCancelarUsuario");

// KPIs
const kpiTotalUsuarios = document.getElementById("kpiTotalUsuarios");
const kpiAdmins = document.getElementById("kpiAdmins");
const kpiSupervisores = document.getElementById("kpiSupervisores");
const kpiAlmaceneros = document.getElementById("kpiAlmaceneros");

// Modal
const modalOverlayUsuario = document.getElementById("modalOverlayUsuario");
const modalTituloUsuario = document.getElementById("modalTituloUsuario");
const usuarioForm = document.getElementById("usuarioForm");
const formErrorUsuario = document.getElementById("formErrorUsuario");
const selectRol = document.getElementById("rol_id");
const inputUsuarioId = document.getElementById("usuarioId");
const inputNombre = document.getElementById("nombre_completo");
const inputEmail = document.getElementById("email");
const inputPassword = document.getElementById("password");
const selectEstado = document.getElementById("estado");
const pwdHint = document.getElementById("pwdHint");
const pwdEditNotice = document.getElementById("pwdEditNotice");

let listaUsuarios = [];
let listaRoles = [];

document.addEventListener("DOMContentLoaded", () => {
    cargarRoles();
    cargarUsuarios();

    if (btnNuevoUsuario) btnNuevoUsuario.addEventListener("click", abrirNuevo);
    if (btnCancelarUsuario) btnCancelarUsuario.addEventListener("click", cerrarModal);
    if (buscarUsuario) buscarUsuario.addEventListener("input", renderizarTabla);

    modalOverlayUsuario.addEventListener("click", (e) => {
        if (e.target === modalOverlayUsuario) cerrarModal();
    });
});

async function cargarRoles() {
    try {
        const res = await fetch(`${API_URL}?action=roles`);
        const resJson = await res.json();
        listaRoles = resJson.data || [];

        selectRol.innerHTML = '<option value="">Seleccionar rol...</option>';
        listaRoles.forEach(r => {
            selectRol.innerHTML += `<option value="${Number(r.id)}">${escapeHtml(r.nombre)} (${escapeHtml(r.descripcion || 'Sin descripción')})</option>`;
        });
    } catch (e) {
        console.warn("Error al cargar roles:", e);
    }
}

async function cargarUsuarios() {
    try {
        const res = await fetch(`${API_URL}?action=listar`);
        const resJson = await res.json();
        listaUsuarios = resJson.data || [];
        actualizarKpis();
        renderizarTabla();
    } catch (err) {
        console.error("Error al cargar usuarios:", err);
        listaUsuarios = [];
        renderizarTabla();
    }
}

function actualizarKpis() {
    kpiTotalUsuarios.textContent = listaUsuarios.length;

    let admins = 0;
    let supervisores = 0;
    let almaceneros = 0;

    listaUsuarios.forEach(u => {
        const rol = (u.nombre_rol || '').toLowerCase();
        if (rol.includes('admin')) admins++;
        else if (rol.includes('producci') || rol.includes('supervis') || rol.includes('taller')) supervisores++;
        else almaceneros++;
    });

    kpiAdmins.textContent = admins;
    kpiSupervisores.textContent = supervisores;
    kpiAlmaceneros.textContent = almaceneros;
}

function renderizarTabla() {
    const texto = buscarUsuario ? buscarUsuario.value.trim().toLowerCase() : "";
    tablaUsuariosBody.innerHTML = "";

    const filtrados = listaUsuarios.filter(u => 
        String(u.nombre_completo || "").toLowerCase().includes(texto) ||
        String(u.email || "").toLowerCase().includes(texto) ||
        String(u.nombre_rol || "").toLowerCase().includes(texto)
    );

    if (filtrados.length === 0) {
        mensajeVacioUsuarios.style.display = "block";
        contadorUsuarios.textContent = "0 usuarios encontrados";
        return;
    }
    mensajeVacioUsuarios.style.display = "none";
    contadorUsuarios.textContent = `${filtrados.length} de ${listaUsuarios.length} usuarios`;

    filtrados.forEach(u => {
        const tr = document.createElement("tr");

        const nombreRol = String(u.nombre_rol || '');
        let badgeRolStyle = "background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;";
        if (nombreRol.toLowerCase().includes('admin')) {
            badgeRolStyle = "background-color: #fef2f2; color: #dc2626; border: 1px solid #fecaca;";
        } else if (nombreRol.toLowerCase().includes('producci')) {
            badgeRolStyle = "background-color: #fefce8; color: #ca8a04; border: 1px solid #fef08a;";
        }

        const esActivo = u.estado === 'Activo';
        const badgeEstado = esActivo 
            ? '<span class="badge badge-activo">Activo</span>' 
            : '<span class="badge badge-inactivo">Inactivo</span>';

        const btnToggleEstado = esActivo
            ? `<button class="btn btn-secondary" style="padding: 2px 6px; font-size: 11px;" onclick="cambiarEstadoUsuario(${Number(u.id)}, false)">Bloquear</button>`
            : `<button class="btn btn-secondary" style="padding: 2px 6px; font-size: 11px; background-color: #16a34a; color: white;" onclick="cambiarEstadoUsuario(${Number(u.id)}, true)">Activar</button>`;

        const btnEliminar = u.id == 1 
            ? `<span style="font-size: 11px; color: #94a3b8;">Protegido</span>` 
            : `<button class="btn btn-danger" style="padding: 2px 6px; font-size: 11px;" onclick="eliminarUsuario(${Number(u.id)})">Eliminar</button>`;

        tr.innerHTML = `
            <td>#${Number(u.id)}</td>
            <td><strong>${escapeHtml(u.nombre_completo)}</strong></td>
            <td><code>${escapeHtml(u.email)}</code></td>
            <td><span class="badge" style="${badgeRolStyle}">${escapeHtml(u.nombre_rol)}</span></td>
            <td>${badgeEstado}</td>
            <td><small style="color: #64748b;">${escapeHtml(u.fecha_registro || '-')}</small></td>
            <td class="actions-cell" style="text-align: center;">
                <button class="btn btn-edit" style="padding: 2px 6px; font-size: 11px;" onclick="abrirEditar(${Number(u.id)})">Editar</button>
                ${btnToggleEstado}
                ${btnEliminar}
            </td>
        `;
        tablaUsuariosBody.appendChild(tr);
    });
}

function abrirNuevo() {
    modalTituloUsuario.textContent = "➕ Nuevo Usuario del Sistema";
    usuarioForm.reset();
    inputUsuarioId.value = "";
    inputPassword.required = true;
    pwdHint.textContent = "*";
    pwdEditNotice.style.display = "none";
    formErrorUsuario.style.display = "none";
    modalOverlayUsuario.style.display = "flex";
}

function abrirEditar(id) {
    const u = listaUsuarios.find(user => user.id == id);
    if (!u) return;

    modalTituloUsuario.textContent = `Editar Usuario: ${u.nombre_completo}`;
    inputUsuarioId.value = u.id;
    inputNombre.value = u.nombre_completo;
    inputEmail.value = u.email;
    selectRol.value = u.rol_id;
    selectEstado.value = u.estado;

    inputPassword.value = "";
    inputPassword.required = false;
    pwdHint.textContent = "(opcional)";
    pwdEditNotice.style.display = "block";
    formErrorUsuario.style.display = "none";

    modalOverlayUsuario.style.display = "flex";
}

function cerrarModal() {
    modalOverlayUsuario.style.display = "none";
}

usuarioForm.addEventListener("submit", async (e) => {
    e.preventDefault();
    formErrorUsuario.style.display = "none";

    const payload = {
        id: inputUsuarioId.value || null,
        nombre_completo: inputNombre.value.trim(),
        email: inputEmail.value.trim(),
        rol_id: parseInt(selectRol.value),
        password: inputPassword.value.trim(),
        estado: selectEstado.value
    };

    if (!payload.nombre_completo || !payload.email || !payload.rol_id) {
        mostrarError("Complete todos los campos obligatorios.");
        return;
    }

    if (!payload.id && (!payload.password || payload.password.length < 6)) {
        mostrarError("La contraseña debe tener al menos 6 caracteres.");
        return;
    }

    try {
        const res = await fetchConCsrf(API_URL, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.exito) {
            cerrarModal();
            alert("✅ " + data.mensaje);
            await cargarUsuarios();
        } else {
            mostrarError(data.error || "No se pudo guardar el usuario.");
        }
    } catch (err) {
        mostrarError("Error de conexión al servidor.");
    }
});

function mostrarError(msg) {
    formErrorUsuario.textContent = msg;
    formErrorUsuario.style.display = "block";
}

window.cambiarEstadoUsuario = async function(id, nuevoEstado) {
    try {
        const res = await fetchConCsrf(`${API_URL}?action=cambiar_estado`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ id, estado: nuevoEstado })
        });
        const data = await res.json();
        if (data.exito) {
            await cargarUsuarios();
        } else {
            alert(data.error || "No se pudo cambiar el estado.");
        }
    } catch (e) {
        alert("Error de red.");
    }
};

window.eliminarUsuario = async function(id) {
    const registro = listaUsuarios.find(item => Number(item.id) === Number(id));
    const nombre = registro ? registro.nombre_completo : "este usuario";
    if (!confirm(`¿Está seguro de eliminar la cuenta de "${nombre}"? Esta acción es irreversible.`)) return;
    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar&id=${id}`, { method: "POST" });
        const data = await res.json();
        if (data.exito) {
            alert("✅ " + data.mensaje);
            await cargarUsuarios();
        } else {
            alert(data.error || "No se pudo eliminar el usuario.");
        }
    } catch (e) {
        alert("Error de conexión.");
    }
};
