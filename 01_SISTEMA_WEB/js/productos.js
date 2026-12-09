// js/productos.js

const API_URL = "../controllers/ProductoController.php";

const tablaBody = document.getElementById("tablaBody");
const mensajeVacio = document.getElementById("mensajeVacio");
const modalOverlay = document.getElementById("modalOverlay");
const modalTitulo = document.getElementById("modalTitulo");
const productoForm = document.getElementById("productoForm");
const formError = document.getElementById("formError");
const buscarProducto = document.getElementById("buscarProducto");
const btnNuevo = document.getElementById("btnNuevo");
const btnCancelar = document.getElementById("btnCancelar");
const btnCerrarSesion = document.getElementById("btnCerrarSesion");

let listaProductos = [];

const usuarioActivo = document.getElementById("usuarioActivo");
if (usuarioActivo) {
    usuarioActivo.textContent = "Usuario: " + obtenerUsuarioActivo();
}
if (btnCerrarSesion) {
    btnCerrarSesion.addEventListener("click", cerrarSesion);
}

async function cargarProductos() {
    try {
        const res = await fetch(`${API_URL}?action=listar`);
        const data = await res.json();
        if (Array.isArray(data)) {
            listaProductos = data;
        } else {
            console.error(data);
            listaProductos = [];
        }
        renderizarTabla();
    } catch (err) {
        console.error("Error al cargar productos:", err);
        listaProductos = [];
        renderizarTabla();
    }
}

function renderizarTabla() {
    const texto = buscarProducto ? buscarProducto.value.trim().toLowerCase() : "";
    tablaBody.innerHTML = "";

    const filtrados = listaProductos.filter(p => 
        String(p.codigo || "").toLowerCase().includes(texto) ||
        String(p.nombre || "").toLowerCase().includes(texto) ||
        String(p.talla || "").toLowerCase().includes(texto) ||
        String(p.color || "").toLowerCase().includes(texto)
    );

    if (filtrados.length === 0) {
        mensajeVacio.style.display = "block";
        return;
    }
    mensajeVacio.style.display = "none";

    filtrados.forEach(p => {
        const fila = document.createElement("tr");
        fila.innerHTML = `
            <td>${Number(p.id)}</td>
            <td><strong>${escapeHtml(p.codigo)}</strong></td>
            <td>${escapeHtml(p.nombre)}</td>
            <td>${escapeHtml(p.descripcion || '-')}</td>
            <td><span class="badge">${escapeHtml(p.talla)}</span></td>
            <td>${escapeHtml(p.color)}</td>
            <td><strong>Bs. ${Number(p.precio).toFixed(2)}</strong></td>
            <td><span class="badge ${p.estado === 'Activo' ? 'badge-activo' : 'badge-inactivo'}">${escapeHtml(p.estado)}</span></td>
            <td class="actions-cell">
                <button class="btn btn-edit" onclick="abrirEditar(${Number(p.id)})">Editar</button>
                <button class="btn btn-danger" onclick="eliminarProducto(${Number(p.id)})">Eliminar</button>
            </td>
        `;
        tablaBody.appendChild(fila);
    });
}

productoForm.addEventListener("submit", async function(e) {
    e.preventDefault();
    formError.textContent = "";

    const payload = {
        id: document.getElementById("productoId").value,
        codigo: document.getElementById("codigo").value.trim().toUpperCase(),
        nombre: document.getElementById("nombre").value.trim(),
        descripcion: document.getElementById("descripcion").value.trim(),
        talla: document.getElementById("talla").value,
        color: document.getElementById("color").value.trim(),
        precio: Number(document.getElementById("precio").value),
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
            cargarProductos();
        } else {
            formError.textContent = data.error || "Ocurrió un error al guardar.";
        }
    } catch (err) {
        formError.textContent = "Error de conexión con el servidor.";
    }
});

async function eliminarProducto(id) {
    const registro = listaProductos.find(item => Number(item.id) === Number(id));
    const nombre = registro ? registro.nombre : "esta prenda";
    if (!confirm(`¿Está seguro de eliminar la prenda "${nombre}"?`)) return;

    try {
        const res = await fetchConCsrf(`${API_URL}?action=eliminar&id=${id}`, { method: "POST" });
        if (res.ok) {
            cargarProductos();
        } else {
            const data = await res.json();
            alert(data.error || "No se pudo eliminar el producto.");
        }
    } catch (err) {
        alert("Error de conexión al eliminar.");
    }
}

function abrirModal() { modalOverlay.classList.add("active"); }
function cerrarModal() {
    modalOverlay.classList.remove("active");
    productoForm.reset();
    document.getElementById("productoId").value = "";
    formError.textContent = "";
}

btnNuevo.addEventListener("click", () => {
    modalTitulo.textContent = "Nueva Prenda";
    document.getElementById("productoId").value = "";
    formError.textContent = "";
    productoForm.reset();
    abrirModal();
});

btnCancelar.addEventListener("click", cerrarModal);

function abrirEditar(id) {
    const p = listaProductos.find(item => Number(item.id) === Number(id));
    if (!p) return;

    modalTitulo.textContent = "Editar Prenda";
    document.getElementById("productoId").value = p.id;
    document.getElementById("codigo").value = p.codigo;
    document.getElementById("nombre").value = p.nombre;
    document.getElementById("descripcion").value = p.descripcion || "";
    document.getElementById("talla").value = p.talla;
    document.getElementById("color").value = p.color;
    document.getElementById("precio").value = p.precio;
    document.getElementById("estado").value = p.estado;
    formError.textContent = "";
    abrirModal();
}

if (buscarProducto) {
    buscarProducto.addEventListener("input", renderizarTabla);
}
modalOverlay.addEventListener("click", e => { if (e.target === modalOverlay) cerrarModal(); });

cargarProductos();

