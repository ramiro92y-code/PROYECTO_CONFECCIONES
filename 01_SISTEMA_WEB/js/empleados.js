// js/empleados.js

const API_URL = "../controllers/EmpleadoController.php";

const tablaBody = document.getElementById("tablaBody");
const mensajeVacio = document.getElementById("mensajeVacio");
const modalOverlay = document.getElementById("modalOverlay");
const modalTitulo = document.getElementById("modalTitulo");
const empleadoForm = document.getElementById("empleadoForm");
const formError = document.getElementById("formError");
const buscarEmpleado = document.getElementById("buscarEmpleado");
const btnNuevo = document.getElementById("btnNuevo");
const btnCancelar = document.getElementById("btnCancelar");
const btnCerrarSesion = document.getElementById("btnCerrarSesion");

let listaEmpleados = [];

const usuarioActivo = document.getElementById("usuarioActivo");
if (usuarioActivo) {
    usuarioActivo.textContent = "Usuario: " + obtenerUsuarioActivo();
}
if (btnCerrarSesion) {
    btnCerrarSesion.addEventListener("click", cerrarSesion);
}

async function cargarEmpleados() {
    try {
        const res = await fetch(`${API_URL}?action=listar`);
        const data = await res.json();
        if (Array.isArray(data)) {
            listaEmpleados = data;
        } else {
            console.error(data);
            listaEmpleados = [];
        }
        renderizarTabla();
    } catch (err) {
        console.error("Error al cargar empleados:", err);
        listaEmpleados = [];
        renderizarTabla();
    }
}

function renderizarTabla() {
    const texto = buscarEmpleado ? buscarEmpleado.value.trim().toLowerCase() : "";
    tablaBody.innerHTML = "";

    const filtrados = listaEmpleados.filter(e => 
        String(e.ci || "").toLowerCase().includes(texto) ||
        String(e.nombre_completo || "").toLowerCase().includes(texto) ||
        String(e.cargo || "").toLowerCase().includes(texto)
    );

    if (filtrados.length === 0) {
        mensajeVacio.style.display = "block";
        return;
    }
    mensajeVacio.style.display = "none";

    filtrados.forEach(e => {
        const fila = document.createElement("tr");
        fila.innerHTML = `
            <td>${Number(e.id)}</td>
            <td><strong>${escapeHtml(e.ci)}</strong></td>
            <td>${escapeHtml(e.nombre_completo)}</td>
            <td>${escapeHtml(e.cargo)}</td>
            <td>${escapeHtml(e.telefono || '-')}</td>
            <td><span class="badge">${escapeHtml(e.tipo_pago)}</span></td>
            <td>Bs. ${Number(e.costo_base_hora).toFixed(2)}</td>
            <td><span class="badge ${e.estado === 'Activo' ? 'badge-activo' : 'badge-inactivo'}">${escapeHtml(e.estado)}</span></td>
            <td class="actions-cell">
                <button class="btn btn-edit" onclick="abrirEditar(${Number(e.id)})">Editar</button>
                <button class="btn btn-danger" onclick="eliminarEmpleado(${Number(e.id)})">Eliminar</button>
            </td>
        `;
        tablaBody.appendChild(fila);
    });
}

empleadoForm.addEventListener("submit", async function(ev) {
    ev.preventDefault();
    formError.textContent = "";

    const payload = {
        id: document.getElementById("empleadoId").value,
        ci: document.getElementById("ci").value.trim(),
        nombres: document.getElementById("nombres").value.trim(),
        apellidos: document.getElementById("apellidos").value.trim(),
        cargo: document.getElementById("cargo").value,
        telefono: document.getElementById("telefono").value.trim(),
        tipo_pago: document.getElementById("tipo_pago").value,
        costo_base_hora: Number(document.getElementById("costo_base_hora").value),
        estado: document.getElementById("estado").value
    };

    try {
        const res = await fetchConCsrf(API_URL, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(payload)
        });

        const data = await res.json();
        if (res.ok) {
            cerrarModal();
            cargarEmpleados();
        } else {
            formError.textContent = data.error || "Ocurrió un error al guardar.";
        }
    } catch (err) {
        formError.textContent = "Error de conexión con el servidor.";
    }
});

async function eliminarEmpleado(id) {
    const registro = listaEmpleados.find(item => Number(item.id) === Number(id));
    const nombre = registro ? registro.nombre_completo : "este empleado";
    if (!confirm(`¿Está seguro de eliminar al empleado "${nombre}"?`)) return;

    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar&id=${id}`, { method: "POST" });
        if (res.ok) {
            cargarEmpleados();
        } else {
            const data = await res.json();
            alert(data.error || "No se pudo eliminar el empleado.");
        }
    } catch (err) {
        alert("Error de conexión al eliminar.");
    }
}

function abrirModal() { modalOverlay.classList.add("active"); }
function cerrarModal() {
    modalOverlay.classList.remove("active");
    empleadoForm.reset();
    document.getElementById("empleadoId").value = "";
    formError.textContent = "";
}

btnNuevo.addEventListener("click", () => {
    modalTitulo.textContent = "Nuevo Empleado";
    document.getElementById("empleadoId").value = "";
    formError.textContent = "";
    empleadoForm.reset();
    abrirModal();
});

btnCancelar.addEventListener("click", cerrarModal);

function abrirEditar(id) {
    const e = listaEmpleados.find(item => Number(item.id) === Number(id));
    if (!e) return;

    modalTitulo.textContent = "Editar Empleado";
    document.getElementById("empleadoId").value = e.id;
    document.getElementById("ci").value = e.ci;
    document.getElementById("nombres").value = e.nombres;
    document.getElementById("apellidos").value = e.apellidos;
    document.getElementById("cargo").value = e.cargo;
    document.getElementById("telefono").value = e.telefono || "";
    document.getElementById("tipo_pago").value = e.tipo_pago;
    document.getElementById("costo_base_hora").value = e.costo_base_hora;
    document.getElementById("estado").value = e.estado;
    formError.textContent = "";
    abrirModal();
}

if (buscarEmpleado) {
    buscarEmpleado.addEventListener("input", renderizarTabla);
}
modalOverlay.addEventListener("click", e => { if (e.target === modalOverlay) cerrarModal(); });

cargarEmpleados();

