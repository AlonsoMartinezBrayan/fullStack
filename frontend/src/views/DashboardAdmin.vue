<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'

const router = useRouter()
const seccionActiva = ref('adeudos') // 'adeudos' | 'clientes' | 'recibos' | 'medidores'
const tabActiva = ref('Todos') // 'Todos' | 'Debe' | 'Al corriente' | 'Abonos'
const tabClientes = ref('lista') // 'lista' | 'nuevo'

// Estado de Adeudos y Pagos
const usuario = ref({ nombre: 'Administrador' })
const resumen = ref({
  total_tomas: 0,
  al_corriente: 0,
  con_adeudo: 0,
  abonos_parciales: 0,
  monto_pendiente: 0,
  pagos_mes: 0,
  recibos_mes: 0
})
const padron = ref([])
const busqueda = ref('')
const cargando = ref(true)
const error = ref('')
const mensajeExito = ref('')
const ultimoFolioGenerado = ref('')

// Estado de Clientes (Bloque 2)
const resumenClientes = ref({
  total_clientes: 0,
  total_comunidades: 1,
  altas_mes: 0,
  siguiente_cuenta: 'TOMA-004'
})
const comunidades = ref([])
const clientes = ref([])
const busquedaClientes = ref('')
const cargandoClientes = ref(false)
const errorClientes = ref('')
const exitoClientes = ref('')

// Formulario Registrar nuevo cliente
const nuevoCliente = ref({
  nombre_completo: '',
  correo_usuario: '',
  id_comunidad: 1,
  telefono: '',
  direccion_domicilio: '',
  password: '',
  meses_adeudo_inicial: 0
})
const mostrarPassCliente = ref(false)
const guardandoCliente = ref(false)

// Estado de Recibos (Bloque 3 + Filtro por Mes y Año)
const resumenRecibos = ref({
  total_recibos: 0,
  total_recibos_historico: 0,
  total_comunidades: 1,
  monto_total_recaudado: 0,
  recibos_mes: 0
})
const recibos = ref([])
const busquedaRecibos = ref('')
const filtroMetodoRecibo = ref('Todos') // 'Todos' | 'Efectivo' | 'Transferencia'
const mesReciboSeleccionado = ref('auto') // 'auto' | 'todos' | 1..12
const anioReciboSeleccionado = ref('auto') // 'auto' | 'todos' | 2026...
const aniosDisponiblesRecibos = ref([new Date().getFullYear()])
const cargandoRecibos = ref(false)
const errorRecibos = ref('')
const reciboSeleccionado = ref(null)

// Estado de Medidores IoT (Bloque 5)
const configMedidores = ref({
  limite_litros_mes: 10000,
  tarifa_por_mil_litros: 5
})
const resumenMedidores = ref({
  consumo_total_litros: 0,
  tomas_excedidas: 0,
  recargos_totales: 0,
  total_medidores: 0
})
const medidores = ref([])
const eventosIoT = ref([])
const busquedaMedidores = ref('')
const cargandoMedidores = ref(false)
const errorMedidores = ref('')
const exitoMedidores = ref('')
const guardandoConfig = ref(false)
const enviandoLecturaId = ref(null)
const litrosPersonalizados = ref({})
const transmisionViva = ref(false)
let intervaloSimulacion = null
let intervaloRefrescoIoT = null

// Estado del modal de cobro / abono
const cuentaACobrar = ref(null)
const tipoCobro = ref('meses') // 'meses' | 'abono'
const mesesDisponibles = ref([])
const mesesSeleccionados = ref([])
const montoAbonoLibre = ref('')
const notaAbono = ref('')
const metodoPago = ref('Efectivo')
const procesandoPago = ref(false)

const NOMBRES_MESES = [
  'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
  'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'
]

function obtenerIniciales(nombre) {
  if (!nombre) return 'US'
  const partes = nombre.trim().split(/\s+/)
  if (partes.length === 1) return partes[0].slice(0, 2).toUpperCase()
  return (partes[0][0] + partes[1][0]).toUpperCase()
}

function escaparHtml(texto) {
  return String(texto ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;')
}

function obtenerMesesPendientes(item) {
  const texto = (item.periodo_mes || '').trim()
  const cantidad = Math.max(1, Number(item.meses_acumulados || 1))

  if (texto.includes(',')) {
    return texto.split(',').map((m) => m.trim()).filter(Boolean)
  }

  if (cantidad === 1 && texto && texto !== 'Sin periodo' && texto !== 'Al corriente') {
    return [texto]
  }

  const parteFinal = texto.includes('-') ? texto.split('-').pop().trim() : texto
  const matchAnio = parteFinal.match(/\d{4}/)
  const anioFin = matchAnio ? Number(matchAnio[0]) : new Date().getFullYear()

  let mesFinIdx = NOMBRES_MESES.findIndex((m) =>
    parteFinal.toLowerCase().includes(m.toLowerCase())
  )
  if (mesFinIdx === -1) {
    mesFinIdx = new Date().getMonth()
  }

  const lista = []
  for (let i = cantidad - 1; i >= 0; i--) {
    const total = anioFin * 12 + mesFinIdx - i
    const y = Math.floor(total / 12)
    const m = ((total % 12) + 12) % 12
    lista.push(`${NOMBRES_MESES[m]} ${y}`)
  }
  return lista
}

async function cargarDashboard() {
  cargando.value = true
  error.value = ''
  try {
    const res = await fetch('/api/dashboard.php')
    if (res.status === 401) {
      router.push('/login')
      return
    }
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo cargar la información')
    }
    usuario.value = data.usuario
    resumen.value = data.resumen
    padron.value = data.padron
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}

async function cargarClientes() {
  cargandoClientes.value = true
  errorClientes.value = ''
  try {
    const res = await fetch('/api/clientes.php')
    if (res.status === 401) {
      router.push('/login')
      return
    }
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo cargar el padrón de clientes')
    }
    resumenClientes.value = data.resumen
    comunidades.value = data.comunidades
    clientes.value = data.clientes

    if (comunidades.value.length > 0) {
      const existe = comunidades.value.some((c) => c.id_comunidad === nuevoCliente.value.id_comunidad)
      if (!existe) {
        nuevoCliente.value.id_comunidad = comunidades.value[0].id_comunidad
      }
    }
  } catch (e) {
    errorClientes.value = e.message
  } finally {
    cargandoClientes.value = false
  }
}

async function cargarRecibos(usarAuto = false) {
  cargandoRecibos.value = true
  errorRecibos.value = ''
  try {
    const params = new URLSearchParams()
    const mesEnvio = usarAuto ? 'auto' : String(mesReciboSeleccionado.value)
    const anioEnvio = usarAuto ? 'auto' : String(anioReciboSeleccionado.value)
    params.set('mes', mesEnvio)
    params.set('anio', anioEnvio)

    const res = await fetch(`/api/recibos.php?${params.toString()}`)
    if (res.status === 401) {
      router.push('/login')
      return
    }
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo cargar el historial de recibos')
    }

    if (data.filtros) {
      mesReciboSeleccionado.value = data.filtros.mes
      anioReciboSeleccionado.value = data.filtros.anio
      if (Array.isArray(data.filtros.anios_disponibles) && data.filtros.anios_disponibles.length > 0) {
        aniosDisponiblesRecibos.value = data.filtros.anios_disponibles
      }
    }

    resumenRecibos.value = data.resumen
    recibos.value = data.recibos
  } catch (e) {
    errorRecibos.value = e.message
  } finally {
    cargandoRecibos.value = false
  }
}

function verTodosLosRecibos() {
  mesReciboSeleccionado.value = 'todos'
  anioReciboSeleccionado.value = 'todos'
  filtroMetodoRecibo.value = 'Todos'
  busquedaRecibos.value = ''
  cargarRecibos(false)
}

function verRecibosMesActual() {
  const ahora = new Date()
  mesReciboSeleccionado.value = ahora.getMonth() + 1
  anioReciboSeleccionado.value = ahora.getFullYear()
  cargarRecibos(false)
}

async function cargarMedidores(silencioso = false) {
  if (!silencioso) {
    cargandoMedidores.value = true
  }
  errorMedidores.value = ''
  try {
    const res = await fetch('/api/consumo.php')
    if (res.status === 401) {
      router.push('/login')
      return
    }
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo cargar la telemetría de medidores')
    }
    if (!guardandoConfig.value && !silencioso) {
      configMedidores.value = {
        limite_litros_mes: Number(data.config?.limite_litros_mes || 10000),
        tarifa_por_mil_litros: Number(data.config?.tarifa_por_mil_litros || 5)
      }
    }
    resumenMedidores.value = data.resumen
    medidores.value = data.medidores || []
    eventosIoT.value = data.eventos || []
  } catch (e) {
    if (!silencioso) {
      errorMedidores.value = e.message
    }
  } finally {
    if (!silencioso) {
      cargandoMedidores.value = false
    }
  }
}

function iniciarRefrescoMedidores() {
  detenerRefrescoMedidores()
  intervaloRefrescoIoT = setInterval(() => {
    if (seccionActiva.value === 'medidores') {
      cargarMedidores(true)
    }
  }, 3000)
}

function detenerRefrescoMedidores() {
  if (intervaloRefrescoIoT) {
    clearInterval(intervaloRefrescoIoT)
    intervaloRefrescoIoT = null
  }
}

function cambiarSeccion(sec) {
  seccionActiva.value = sec
  if (sec === 'clientes') {
    detenerRefrescoMedidores()
    cargarClientes()
  } else if (sec === 'recibos') {
    detenerRefrescoMedidores()
    cargarRecibos()
  } else if (sec === 'medidores') {
    cargarMedidores(false)
    iniciarRefrescoMedidores()
  } else {
    detenerRefrescoMedidores()
    cargarDashboard()
  }
}

async function guardarConfigMedidores() {
  guardandoConfig.value = true
  errorMedidores.value = ''
  exitoMedidores.value = ''
  try {
    const res = await fetch('/api/registrar_consumo.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        accion: 'actualizar_config',
        limite_litros_mes: Number(configMedidores.value.limite_litros_mes),
        tarifa_por_mil_litros: Number(configMedidores.value.tarifa_por_mil_litros)
      })
    })
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo actualizar la configuración')
    }
    exitoMedidores.value = data.message
    await cargarMedidores(true)
  } catch (e) {
    errorMedidores.value = e.message
  } finally {
    guardandoConfig.value = false
  }
}

async function simularLectura(medidor, litros, origen = 'Simulador Web') {
  const cant = Number(litros)
  if (!medidor || isNaN(cant) || cant <= 0) return
  enviandoLecturaId.value = medidor.id_contrato
  errorMedidores.value = ''
  try {
    const res = await fetch('/api/registrar_consumo.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        accion: 'agregar',
        id_contrato: medidor.id_contrato,
        numero_cuenta: medidor.numero_cuenta,
        litros_nuevos: cant,
        origen
      })
    })
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo registrar la lectura')
    }
    exitoMedidores.value = data.message
    litrosPersonalizados.value[medidor.id_contrato] = ''
    await Promise.all([cargarMedidores(true), cargarDashboard()])
  } catch (e) {
    errorMedidores.value = e.message
  } finally {
    enviandoLecturaId.value = null
  }
}

async function reiniciarMedidor(medidor) {
  if (!medidor) return
  enviandoLecturaId.value = medidor.id_contrato
  errorMedidores.value = ''
  try {
    const res = await fetch('/api/registrar_consumo.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        accion: 'reiniciar',
        id_contrato: medidor.id_contrato
      })
    })
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo reiniciar el medidor')
    }
    exitoMedidores.value = data.message
    await Promise.all([cargarMedidores(true), cargarDashboard()])
  } catch (e) {
    errorMedidores.value = e.message
  } finally {
    enviandoLecturaId.value = null
  }
}

function toggleTransmisionViva() {
  if (transmisionViva.value) {
    transmisionViva.value = false
    if (intervaloSimulacion) {
      clearInterval(intervaloSimulacion)
      intervaloSimulacion = null
    }
    exitoMedidores.value = 'Transmisión IoT automática detenida.'
    return
  }

  if (medidores.value.length === 0) {
    errorMedidores.value = 'No hay tomas registradas para simular.'
    return
  }

  transmisionViva.value = true
  exitoMedidores.value = 'Transmisión IoT en vivo activada (enviando lecturas cada 3 segundos)...'

  const ejecutarPulso = () => {
    if (!medidores.value.length) return
    const idx = Math.floor(Math.random() * medidores.value.length)
    const elegido = medidores.value[idx]
    const pulsos = [650, 1100, 1750, 2300]
    const litros = pulsos[Math.floor(Math.random() * pulsos.length)]
    simularLectura(elegido, litros, 'IoT Auto-Stream')
  }

  ejecutarPulso()
  intervaloSimulacion = setInterval(ejecutarPulso, 3000)
}

async function registrarNuevoCliente() {
  errorClientes.value = ''
  exitoClientes.value = ''
  guardandoCliente.value = true

  try {
    const res = await fetch('/api/crear_cliente.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(nuevoCliente.value)
    })
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo registrar el cliente')
    }

    exitoClientes.value = `Cliente registrado correctamente con número de cuenta ${data.numero_cuenta}.`
    nuevoCliente.value = {
      nombre_completo: '',
      correo_usuario: '',
      id_comunidad: comunidades.value[0]?.id_comunidad || 1,
      telefono: '',
      direccion_domicilio: '',
      password: '',
      meses_adeudo_inicial: 0
    }
    tabClientes.value = 'lista'
    await Promise.all([cargarClientes(), cargarDashboard(), cargarMedidores(true)])
  } catch (e) {
    errorClientes.value = e.message
  } finally {
    guardandoCliente.value = false
  }
}

async function cerrarSesion() {
  detenerRefrescoMedidores()
  if (intervaloSimulacion) {
    clearInterval(intervaloSimulacion)
    intervaloSimulacion = null
  }
  await fetch('/api/logout.php', { method: 'POST' })
  router.push('/login')
}

function abrirModalCobro(item) {
  cuentaACobrar.value = item
  tipoCobro.value = 'meses'
  metodoPago.value = 'Efectivo'
  montoAbonoLibre.value = ''
  notaAbono.value = ''
  mesesDisponibles.value = obtenerMesesPendientes(item)
  mesesSeleccionados.value = mesesDisponibles.value.length ? [mesesDisponibles.value[0]] : []
  mensajeExito.value = ''
  ultimoFolioGenerado.value = ''
  error.value = ''
}

function cerrarModalCobro() {
  if (!procesandoPago.value) {
    cuentaACobrar.value = null
  }
}

function seleccionarTodosMeses() {
  if (mesesSeleccionados.value.length === mesesDisponibles.value.length) {
    mesesSeleccionados.value = []
  } else {
    mesesSeleccionados.value = [...mesesDisponibles.value]
  }
}

const montoACobrar = computed(() => {
  if (!cuentaACobrar.value) return 0
  const maxTotal = Number(cuentaACobrar.value.total_adeudado || 0)
  const cuota = Number(cuentaACobrar.value.cuota_fija_aplicada || 50)

  if (tipoCobro.value === 'meses') {
    if (mesesSeleccionados.value.length === 0) return 0
    if (mesesSeleccionados.value.length === mesesDisponibles.value.length) return maxTotal
    return Math.min(mesesSeleccionados.value.length * cuota, maxTotal)
  }

  const abono = Number(montoAbonoLibre.value)
  if (isNaN(abono) || abono <= 0) return 0
  return Math.min(abono, maxTotal)
})

const saldoRestante = computed(() => {
  if (!cuentaACobrar.value) return 0
  const maxTotal = Number(cuentaACobrar.value.total_adeudado || 0)
  return Math.max(0, maxTotal - montoACobrar.value)
})

async function confirmarPago() {
  if (!cuentaACobrar.value || montoACobrar.value <= 0) return
  procesandoPago.value = true
  error.value = ''

  let mesesPagados = 0
  let conceptoPago = ''
  let periodoRestante = ''

  if (tipoCobro.value === 'meses') {
    mesesPagados = mesesSeleccionados.value.length
    const tieneExtra = Number(cuentaACobrar.value.cargo_extra_consumo || 0) > 0
      && mesesSeleccionados.value.length === mesesDisponibles.value.length
    conceptoPago = tieneExtra
      ? `Pago de: ${mesesSeleccionados.value.join(', ')} (+ exceso de consumo)`
      : `Pago de: ${mesesSeleccionados.value.join(', ')}`
    const restantes = mesesDisponibles.value.filter((m) => !mesesSeleccionados.value.includes(m))
    periodoRestante = restantes.join(', ')
  } else {
    mesesPagados = 0
    conceptoPago = notaAbono.value.trim()
      ? `Abono (${notaAbono.value.trim()})`
      : 'Abono parcial a cuenta'
  }

  try {
    const res = await fetch('/api/registrar_pago.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        id_adeudo: cuentaACobrar.value.id_adeudo,
        monto_pagado: montoACobrar.value,
        meses_pagados: mesesPagados,
        concepto_pago: conceptoPago,
        periodo_restante: periodoRestante,
        metodo_pago: metodoPago.value
      })
    })
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'Error al registrar el pago')
    }

    const cuentaLiquidada = Number(data.saldo_restante) <= 0
    const idContratoPagado = cuentaACobrar.value.id_contrato

    if (cuentaLiquidada) {
      try {
        await fetch('/api/registrar_consumo.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            accion: 'reiniciar',
            id_contrato: idContratoPagado,
            origen: 'Liquidado en caja',
            descontar_adeudo: false
          })
        })
      } catch (_) {
        // El pago ya quedó registrado; el reinicio del medidor no interrumpe la confirmación
      }
    }

    const textoSaldo = cuentaLiquidada
      ? 'Cuenta liquidada (Al corriente) y medidor reiniciado a 0 L.'
      : `Saldo restante: $${formatearDinero(data.saldo_restante)}.`

    ultimoFolioGenerado.value = data.folio || ''
    mensajeExito.value = `Cobro registrado por $${formatearDinero(data.monto_pagado)} (${data.folio}). ${textoSaldo}`
    cuentaACobrar.value = null
    await Promise.all([cargarDashboard(), cargarRecibos(true), cargarMedidores(true)])
  } catch (e) {
    error.value = e.message
  } finally {
    procesandoPago.value = false
  }
}

async function abrirUltimoRecibo() {
  if (!ultimoFolioGenerado.value) return
  if (recibos.value.length === 0) {
    await cargarRecibos(true)
  }
  const encontrado = recibos.value.find((r) => r.folio_recibo === ultimoFolioGenerado.value)
  if (encontrado) {
    reciboSeleccionado.value = encontrado
  } else {
    cambiarSeccion('recibos')
  }
}

function abrirVistaRecibo(recibo) {
  reciboSeleccionado.value = recibo
}

function cerrarVistaRecibo() {
  reciboSeleccionado.value = null
}

function imprimirRecibo(recibo) {
  if (!recibo) return
  const ventana = window.open('', '_blank', 'width=840,height=920')
  if (!ventana) {
    errorRecibos.value = 'Tu navegador bloqueó la ventana de impresión. Permite ventanas emergentes para guardar el PDF.'
    return
  }

  const saldoTexto =
    Number(recibo.saldo_actual_cuenta) > 0
      ? `$${formatearDinero(recibo.saldo_actual_cuenta)} MXN (Saldo pendiente)`
      : '$0.00 MXN (Al corriente)'

  const html = `<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <title>Recibo ${escaparHtml(recibo.folio_recibo)} - UNIKA</title>
  ${'<' + 'style>'}
    @page { size: letter; margin: 14mm; }
    * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Arial, sans-serif; }
    body {
      background: #f1f5f9;
      color: #0f172a;
      padding: 24px;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
    .sheet {
      max-width: 720px;
      margin: 0 auto;
      background: #ffffff;
      border-radius: 18px;
      overflow: hidden;
      border: 1px solid #cbd5e1;
      box-shadow: 0 12px 30px rgba(15, 23, 42, 0.08);
    }
    .header {
      background: linear-gradient(120deg, #0b2447 0%, #104e75 55%, #1985a1 100%);
      color: #ffffff;
      padding: 28px 32px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 20px;
    }
    .brand h1 { font-size: 22px; font-weight: 800; letter-spacing: 0.02em; }
    .brand p { font-size: 12px; color: #bae6fd; margin-top: 4px; line-height: 1.4; }
    .folio-box {
      text-align: right;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.25);
      padding: 12px 16px;
      border-radius: 12px;
      min-width: 190px;
    }
    .folio-label { font-size: 10px; text-transform: uppercase; letter-spacing: 0.08em; color: #bae6fd; }
    .folio-code { font-size: 18px; font-weight: 800; margin-top: 2px; color: #ffffff; }
    .folio-date { font-size: 11px; color: #e0f2fe; margin-top: 4px; }
    .body { padding: 28px 32px; }
    .status-strip {
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: #ecfeff;
      border: 1px solid #a5f3fc;
      border-radius: 12px;
      padding: 12px 16px;
      margin-bottom: 22px;
      font-size: 13px;
    }
    .badge-paid {
      background: #10b981;
      color: #ffffff;
      font-weight: 700;
      font-size: 11px;
      padding: 4px 10px;
      border-radius: 999px;
      text-transform: uppercase;
      letter-spacing: 0.05em;
    }
    .section-title {
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: #0369a1;
      margin-bottom: 10px;
    }
    .info-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px 20px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 16px 18px;
      margin-bottom: 24px;
    }
    .info-item label { display: block; font-size: 11px; color: #64748b; margin-bottom: 2px; }
    .info-item span { font-size: 13.5px; font-weight: 600; color: #0f172a; }
    .info-full { grid-column: 1 / -1; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 22px; }
    th {
      text-align: left;
      font-size: 12px;
      color: #475569;
      background: #f1f5f9;
      padding: 10px 12px;
      border-bottom: 1.5px solid #cbd5e1;
    }
    td {
      padding: 14px 12px;
      font-size: 13.5px;
      border-bottom: 1px solid #e2e8f0;
    }
    .right { text-align: right; }
    .total-box {
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: #0b2447;
      color: #ffffff;
      padding: 16px 20px;
      border-radius: 12px;
      margin-bottom: 18px;
    }
    .total-box .label { font-size: 13px; color: #bae6fd; font-weight: 600; }
    .total-box .amount { font-size: 24px; font-weight: 800; }
    .saldo-note {
      font-size: 12.5px;
      color: #334155;
      background: #f8fafc;
      border-left: 4px solid #06b6d4;
      padding: 10px 14px;
      border-radius: 6px;
      margin-bottom: 34px;
    }
    .signatures {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 40px;
      margin-top: 20px;
      margin-bottom: 24px;
    }
    .sig-line {
      border-top: 1px solid #94a3b8;
      padding-top: 8px;
      text-align: center;
      font-size: 12px;
      color: #475569;
    }
    .sig-line strong { display: block; color: #0f172a; margin-bottom: 2px; }
    .footer {
      border-top: 1px dashed #cbd5e1;
      padding-top: 14px;
      text-align: center;
      font-size: 11px;
      color: #64748b;
      line-height: 1.5;
    }
    @media print {
      body { background: #ffffff; padding: 0; }
      .sheet { box-shadow: none; border: 1px solid #cbd5e1; }
    }
  ${'</' + 'style>'}
</head>
<body>
  <div class="sheet">
    <div class="header">
      <div class="brand">
        <h1>UNIKA · Control Claro del Agua</h1>
        <p>Comité de Agua Potable · ${escaparHtml(recibo.comunidad)}<br />Delegación Álvaro Obregón, Ciudad Valles, S.L.P.</p>
      </div>
      <div class="folio-box">
        <div class="folio-label">Comprobante de Pago</div>
        <div class="folio-code">${escaparHtml(recibo.folio_recibo)}</div>
        <div class="folio-date">Emitido: ${escaparHtml(recibo.fecha_emision)}</div>
      </div>
    </div>

    <div class="body">
      <div class="status-strip">
        <span><strong>Fecha de pago:</strong> ${escaparHtml(recibo.fecha_pago)} · ${escaparHtml(recibo.hora_pago)} hrs</span>
        <span class="badge-paid">Pago Confirmado</span>
      </div>

      <div class="section-title">Datos del Titular y Toma</div>
      <div class="info-grid">
        <div class="info-item">
          <label>Titular de la cuenta</label>
          <span>${escaparHtml(recibo.nombre_completo)}</span>
        </div>
        <div class="info-item">
          <label>Número de cuenta</label>
          <span>${escaparHtml(recibo.numero_cuenta)}</span>
        </div>
        <div class="info-item">
          <label>Comunidad</label>
          <span>${escaparHtml(recibo.comunidad)}</span>
        </div>
        <div class="info-item">
          <label>Teléfono de contacto</label>
          <span>${escaparHtml(recibo.telefono)}</span>
        </div>
        <div class="info-item info-full">
          <label>Domicilio registrado</label>
          <span>${escaparHtml(recibo.direccion_domicilio)}</span>
        </div>
      </div>

      <div class="section-title">Detalle del Movimiento</div>
      <table>
        <thead>
          <tr>
            <th>Concepto</th>
            <th>Método de pago</th>
            <th class="right">Importe</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td><strong>${escaparHtml(recibo.concepto_pago)}</strong></td>
            <td>${escaparHtml(recibo.metodo_pago)}</td>
            <td class="right"><strong>$${formatearDinero(recibo.monto_pagado)} MXN</strong></td>
          </tr>
        </tbody>
      </table>

      <div class="total-box">
        <span class="label">TOTAL PAGADO</span>
        <span class="amount">$${formatearDinero(recibo.monto_pagado)} MXN</span>
      </div>

      <div class="saldo-note">
        <strong>Estado actual de la cuenta al momento de impresión:</strong> ${escaparHtml(saldoTexto)}
      </div>

      <div class="signatures">
        <div class="sig-line">
          <strong>${escaparHtml(recibo.cajero_nombre)}</strong>
          Recibió · Comité de Agua Potable
        </div>
        <div class="sig-line">
          <strong>${escaparHtml(recibo.nombre_completo)}</strong>
          Titular / Usuario del Servicio
        </div>
      </div>

      <div class="footer">
        Este comprobante digital valida el registro del pago en el sistema centralizado UNIKA.<br />
        Conserve este folio (${escaparHtml(recibo.folio_recibo)}) para cualquier aclaración ante el comité local.
      </div>
    </div>
  </div>
  ${'<' + 'script>'}
    window.onload = function () {
      setTimeout(function () { window.print(); }, 250);
    };
  ${'</' + 'script>'}
</body>
</html>`

  ventana.document.open()
  ventana.document.write(html)
  ventana.document.close()
}

const tituloSeccion = computed(() => {
  if (tabActiva.value === 'Debe') return 'Deudores'
  if (tabActiva.value === 'Al corriente') return 'Al corriente'
  if (tabActiva.value === 'Abonos') return 'Abonos parciales'
  return 'Adeudos y pagos'
})

const padronFiltrado = computed(() => {
  return padron.value.filter((item) => {
    const texto = busqueda.value.toLowerCase()
    const coincideTexto =
      item.nombre_completo.toLowerCase().includes(texto) ||
      item.numero_cuenta.toLowerCase().includes(texto) ||
      (item.comunidad || '').toLowerCase().includes(texto)

    if (!coincideTexto) return false

    if (tabActiva.value === 'Todos') return true
    if (tabActiva.value === 'Al corriente') {
      return item.estado_adeudo === 'Al corriente' || Number(item.total_adeudado) <= 0
    }
    if (tabActiva.value === 'Debe') {
      return item.estado_adeudo !== 'Al corriente' && Number(item.total_adeudado) > 0
    }
    if (tabActiva.value === 'Abonos') {
      return Boolean(item.es_abono_parcial)
    }
    return true
  })
})

const clientesFiltrados = computed(() => {
  const texto = busquedaClientes.value.toLowerCase().trim()
  if (!texto) return clientes.value
  return clientes.value.filter((c) =>
    c.nombre_completo.toLowerCase().includes(texto) ||
    c.numero_cuenta.toLowerCase().includes(texto) ||
    (c.telefono || '').toLowerCase().includes(texto) ||
    (c.comunidad || '').toLowerCase().includes(texto) ||
    (c.correo_usuario || '').toLowerCase().includes(texto)
  )
})

const etiquetaPeriodoRecibos = computed(() => {
  const mes = mesReciboSeleccionado.value
  const anio = anioReciboSeleccionado.value
  const esMesEspecifico = typeof mes === 'number' || (mes !== 'todos' && mes !== 'auto' && !isNaN(Number(mes)))
  const esAnioEspecifico = typeof anio === 'number' || (anio !== 'todos' && anio !== 'auto' && !isNaN(Number(anio)))

  const nombreMes = esMesEspecifico ? NOMBRES_MESES[Number(mes) - 1] || '' : ''
  if (nombreMes && esAnioEspecifico) return `${nombreMes} ${anio}`
  if (nombreMes) return `${nombreMes} (todos los años)`
  if (esAnioEspecifico) return `Año ${anio}`
  return 'Todo el historial'
})

const filtroPeriodoActivo = computed(() => {
  return mesReciboSeleccionado.value !== 'todos' || anioReciboSeleccionado.value !== 'todos'
})

const recibosFiltrados = computed(() => {
  const texto = busquedaRecibos.value.toLowerCase().trim()
  return recibos.value.filter((r) => {
    const coincideMetodo =
      filtroMetodoRecibo.value === 'Todos' || r.metodo_pago === filtroMetodoRecibo.value

    if (!coincideMetodo) return false
    if (!texto) return true

    return (
      r.nombre_completo.toLowerCase().includes(texto) ||
      r.numero_cuenta.toLowerCase().includes(texto) ||
      r.folio_recibo.toLowerCase().includes(texto) ||
      (r.comunidad || '').toLowerCase().includes(texto) ||
      (r.concepto_pago || '').toLowerCase().includes(texto)
    )
  })
})

const medidoresFiltrados = computed(() => {
  const texto = busquedaMedidores.value.toLowerCase().trim()
  if (!texto) return medidores.value
  return medidores.value.filter((m) =>
    m.nombre_completo.toLowerCase().includes(texto) ||
    m.numero_cuenta.toLowerCase().includes(texto) ||
    (m.comunidad || '').toLowerCase().includes(texto)
  )
})

function textoEstado(item) {
  if (item.estado_adeudo === 'Al corriente' || Number(item.total_adeudado) <= 0) {
    return 'Al corriente'
  }
  if (item.es_abono_parcial) {
    return 'Abono parcial'
  }
  return 'Debe'
}

function claseEstado(item) {
  if (item.estado_adeudo === 'Al corriente' || Number(item.total_adeudado) <= 0) {
    return 'status-ok'
  }
  if (item.es_abono_parcial) {
    return 'status-pending'
  }
  return 'status-debt'
}

function claseConsumo(estado) {
  if (estado === 'Excedido') return 'status-debt'
  if (estado === 'Cerca del límite') return 'status-pending'
  return 'status-ok'
}

function claseBarraConsumo(estado) {
  if (estado === 'Excedido') return 'bar-red'
  if (estado === 'Cerca del límite') return 'bar-amber'
  return 'bar-cyan'
}

function formatearDinero(valor) {
  return Number(valor || 0).toLocaleString('es-MX', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  })
}

function formatearLitros(valor) {
  return Number(valor || 0).toLocaleString('es-MX', {
    maximumFractionDigits: 0
  })
}

onMounted(() => {
  cargarDashboard()
  cargarClientes()
  cargarRecibos(true)
  cargarMedidores(true)
})

onUnmounted(() => {
  detenerRefrescoMedidores()
  if (intervaloSimulacion) {
    clearInterval(intervaloSimulacion)
    intervaloSimulacion = null
  }
})
</script>

<template>
  <div class="water-backdrop">
    <!-- Menú lateral flotante azul marino -->
    <aside class="sidebar">
      <div class="sidebar-top">
        <div class="brand-row">
          <div class="logo-drop-wrap">
            <svg viewBox="0 0 64 64" class="drop-svg logo-drop">
              <defs>
                <radialGradient id="dropLogoGrad" cx="35%" cy="30%" r="70%">
                  <stop offset="0%" stop-color="#a5f3fc" />
                  <stop offset="45%" stop-color="#06b6d4" />
                  <stop offset="100%" stop-color="#0369a1" />
                </radialGradient>
              </defs>
              <path
                d="M32 6 C32 6 12 28 12 42 C12 53 21 60 32 60 C43 60 52 53 52 42 C52 28 32 6 32 6 Z"
                fill="url(#dropLogoGrad)"
              />
              <ellipse cx="25" cy="36" rx="5" ry="9" fill="rgba(255,255,255,0.45)" transform="rotate(-18 25 36)" />
            </svg>
          </div>
          <div class="brand-text">
            <span>Control claro</span>
            <span>del agua</span>
          </div>
        </div>

        <nav class="sidebar-nav">
          <button
            class="nav-item"
            :class="{ active: seccionActiva === 'adeudos' }"
            @click="cambiarSeccion('adeudos')"
          >
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
              <circle cx="12" cy="12" r="9" />
              <path d="M14.5 9.5c0-1.1-1.1-2-2.5-2s-2.5.9-2.5 2 1.1 1.8 2.5 2.2 2.5 1.1 2.5 2.3-1.1 2-2.5 2-2.5-.9-2.5-2" />
              <path d="M12 6v1.5M12 16.5V18" />
            </svg>
            <span>Adeudos</span>
          </button>

          <button
            class="nav-item"
            :class="{ active: seccionActiva === 'clientes' }"
            @click="cambiarSeccion('clientes')"
          >
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
              <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
              <circle cx="9" cy="7" r="4" />
              <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
              <path d="M16 3.13a4 4 0 0 1 0 7.75" />
            </svg>
            <span>Clientes</span>
          </button>

          <button
            class="nav-item"
            :class="{ active: seccionActiva === 'recibos' }"
            @click="cambiarSeccion('recibos')"
          >
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
              <path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2z" />
              <path d="M9 7h6M9 11h6M9 15h4" />
            </svg>
            <span>Recibos</span>
          </button>

          <button
            class="nav-item"
            :class="{ active: seccionActiva === 'medidores' }"
            @click="cambiarSeccion('medidores')"
          >
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
              <path d="M12 3a9 9 0 1 0 9 9" />
              <path d="M12 12l5-5" />
              <circle cx="12" cy="12" r="2" />
              <path d="M19 3v4M17 5h4" />
            </svg>
            <span>Medidores IoT</span>
          </button>
        </nav>
      </div>

      <!-- Ondas decorativas sutiles -->
      <svg class="sidebar-waves" viewBox="0 0 240 90" preserveAspectRatio="none">
        <path d="M0 30 Q 40 10 80 30 T 160 30 T 240 30" fill="none" stroke="rgba(255,255,255,0.08)" stroke-width="2" />
        <path d="M0 50 Q 40 30 80 50 T 160 50 T 240 50" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="2" />
        <path d="M0 70 Q 40 50 80 70 T 160 70 T 240 70" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="2" />
      </svg>

      <div class="sidebar-footer">
        <div class="admin-profile">
          <div class="admin-avatar">{{ obtenerIniciales(usuario.nombre) }}</div>
          <span class="admin-name">{{ usuario.nombre }}</span>
        </div>
        <button class="btn-logout" @click="cerrarSesion">Cerrar sesión</button>
      </div>
    </aside>

    <!-- Área principal -->
    <main class="main-area">
      <!-- ==================== MÓDULO 1: ADEUDOS Y PAGOS ==================== -->
      <template v-if="seccionActiva === 'adeudos'">
        <section class="hero-header">
          <div class="hero-bg">
            <svg class="hero-waves" viewBox="0 0 1200 220" preserveAspectRatio="none">
              <path d="M0,160 C260,80 480,220 760,110 C980,25 1100,90 1200,50 L1200,220 L0,220 Z" fill="rgba(56, 189, 248, 0.16)" />
              <path d="M0,190 C320,120 620,240 900,140 C1060,85 1140,120 1200,95 L1200,220 L0,220 Z" fill="rgba(103, 232, 249, 0.18)" />
            </svg>
            <h1 class="hero-title">{{ tituloSeccion }}</h1>
          </div>

          <div class="kpi-grid">
            <div v-if="tabActiva !== 'Al corriente'" class="kpi-card kpi-coral">
              <div class="kpi-icon-circle icon-coral">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropRed" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#fecaca" />
                      <stop offset="45%" stop-color="#f87171" />
                      <stop offset="100%" stop-color="#dc2626" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropRed)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">TOTAL ADEUDADO</div>
                <div class="kpi-value">${{ formatearDinero(resumen.monto_pendiente) }}</div>
                <div class="kpi-sub">{{ resumen.con_adeudo }} cuentas con adeudo</div>
              </div>
            </div>

            <div v-if="tabActiva === 'Abonos'" class="kpi-card kpi-amber">
              <div class="kpi-icon-circle icon-amber">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropAmber" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#fef08a" />
                      <stop offset="45%" stop-color="#f59e0b" />
                      <stop offset="100%" stop-color="#b45309" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropAmber)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">Con abono parcial</div>
                <div class="kpi-value">{{ resumen.abonos_parciales }}</div>
                <div class="kpi-sub">cuentas con saldo restante</div>
              </div>
            </div>

            <div v-else-if="tabActiva !== 'Debe'" class="kpi-card kpi-mint">
              <div class="kpi-icon-circle icon-mint">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropGreen" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#a7f3d0" />
                      <stop offset="45%" stop-color="#10b981" />
                      <stop offset="100%" stop-color="#047857" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropGreen)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">Clientes al corriente</div>
                <div class="kpi-value">{{ resumen.al_corriente }}</div>
                <div class="kpi-sub">de {{ resumen.total_tomas }} cuentas registradas</div>
              </div>
            </div>

            <div class="kpi-card kpi-cyan">
              <div class="kpi-icon-circle icon-cyan">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropBlue" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#bae6fd" />
                      <stop offset="45%" stop-color="#0ea5e9" />
                      <stop offset="100%" stop-color="#0284c7" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropBlue)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">Pagos este mes</div>
                <div class="kpi-value">${{ formatearDinero(resumen.pagos_mes) }}</div>
                <div class="kpi-sub">{{ resumen.recibos_mes }} recibos generados</div>
              </div>
            </div>
          </div>
        </section>

        <div v-if="mensajeExito" class="alert-success alert-row">
          <span>{{ mensajeExito }}</span>
          <button v-if="ultimoFolioGenerado" class="btn-alert-receipt" @click="abrirUltimoRecibo">
            Ver / Imprimir recibo
          </button>
        </div>
        <div v-if="error" class="alert-error">{{ error }}</div>

        <section class="table-card">
          <div class="controls-bar">
            <div class="pill-tabs">
              <button class="pill-tab" :class="{ active: tabActiva === 'Todos' }" @click="tabActiva = 'Todos'">
                Todos los registros
              </button>
              <button class="pill-tab" :class="{ active: tabActiva === 'Debe' }" @click="tabActiva = 'Debe'">
                Con adeudo
              </button>
              <button class="pill-tab" :class="{ active: tabActiva === 'Al corriente' }" @click="tabActiva = 'Al corriente'">
                Al corriente
              </button>
              <button class="pill-tab" :class="{ active: tabActiva === 'Abonos' }" @click="tabActiva = 'Abonos'">
                Abonos parciales
                <span v-if="resumen.abonos_parciales > 0" class="tab-badge">
                  {{ resumen.abonos_parciales }}
                </span>
              </button>
            </div>

            <div class="search-wrap">
              <input v-model="busqueda" type="text" class="search-input" placeholder="Buscar cliente o cuenta..." />
              <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="7" />
                <path d="M20 20l-3.5-3.5" />
              </svg>
            </div>
          </div>

          <div class="table-scroll">
            <div v-if="cargando" class="empty-msg">Cargando registros desde MySQL...</div>
            <div v-else-if="padronFiltrado.length === 0" class="empty-msg">
              No hay registros en esta categoría.
            </div>

            <table v-else>
              <thead>
                <tr>
                  <th>Cliente</th>
                  <th>No. Cuenta</th>
                  <th>Comunidad</th>
                  <th>Último pago</th>
                  <th>Monto adeudado</th>
                  <th>Estado</th>
                  <th>Acción</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in padronFiltrado" :key="item.id_contrato">
                  <td>
                    <div class="client-cell">
                      <div class="client-avatar">{{ obtenerIniciales(item.nombre_completo) }}</div>
                      <div>
                        <div class="client-name">{{ item.nombre_completo }}</div>
                        <div class="client-sub">
                          {{ item.periodo_mes }}
                          <span v-if="item.es_abono_parcial" class="abono-hint">
                            · Abonado: ${{ formatearDinero(item.total_abonado) }}
                          </span>
                          <span v-if="Number(item.cargo_extra_consumo) > 0" class="excess-hint">
                            · Exceso IoT: +${{ formatearDinero(item.cargo_extra_consumo) }}
                          </span>
                        </div>
                      </div>
                    </div>
                  </td>
                  <td><span class="account-pill">{{ item.numero_cuenta }}</span></td>
                  <td class="text-muted">{{ item.comunidad }}</td>
                  <td class="text-muted">{{ item.ultimo_pago }}</td>
                  <td class="amount-col">${{ formatearDinero(item.total_adeudado) }}</td>
                  <td>
                    <span class="status-pill" :class="claseEstado(item)">
                      <span class="pill-dot"></span>
                      {{ textoEstado(item) }}
                    </span>
                  </td>
                  <td>
                    <button
                      v-if="item.estado_adeudo !== 'Al corriente' && Number(item.total_adeudado) > 0"
                      class="btn-cobrar"
                      @click="abrirModalCobro(item)"
                    >
                      Cobrar / Abonar
                    </button>
                    <span v-else class="btn-liquidado">✓ Liquidado</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </template>

      <!-- ==================== MÓDULO 2: CLIENTES REGISTRADOS ==================== -->
      <template v-else-if="seccionActiva === 'clientes'">
        <section class="hero-header">
          <div class="hero-bg">
            <svg class="hero-waves" viewBox="0 0 1200 220" preserveAspectRatio="none">
              <path d="M0,160 C260,80 480,220 760,110 C980,25 1100,90 1200,50 L1200,220 L0,220 Z" fill="rgba(56, 189, 248, 0.16)" />
              <path d="M0,190 C320,120 620,240 900,140 C1060,85 1140,120 1200,95 L1200,220 L0,220 Z" fill="rgba(103, 232, 249, 0.18)" />
            </svg>
            <h1 class="hero-title">
              {{ tabClientes === 'lista' ? 'Clientes registrados' : 'Registrar nuevo cliente' }}
            </h1>
          </div>

          <div class="kpi-grid kpi-grid-two">
            <div class="kpi-card kpi-mint">
              <div class="kpi-icon-circle icon-mint">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropClients1" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#a7f3d0" />
                      <stop offset="45%" stop-color="#10b981" />
                      <stop offset="100%" stop-color="#047857" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropClients1)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">Total de clientes</div>
                <div class="kpi-value">{{ resumenClientes.total_clientes }}</div>
                <div class="kpi-sub">
                  en {{ resumenClientes.total_comunidades }}
                  {{ resumenClientes.total_comunidades === 1 ? 'comunidad' : 'comunidades' }}
                </div>
              </div>
            </div>

            <div class="kpi-card kpi-cyan">
              <div class="kpi-icon-circle icon-cyan">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropClients2" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#bae6fd" />
                      <stop offset="45%" stop-color="#0ea5e9" />
                      <stop offset="100%" stop-color="#0284c7" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropClients2)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">Altas de este mes</div>
                <div class="kpi-value">{{ resumenClientes.altas_mes }}</div>
                <div class="kpi-sub">nuevos registros</div>
              </div>
            </div>
          </div>
        </section>

        <div v-if="exitoClientes" class="alert-success">{{ exitoClientes }}</div>
        <div v-if="errorClientes" class="alert-error">{{ errorClientes }}</div>

        <section class="table-card">
          <div class="controls-bar">
            <div class="pill-tabs">
              <button class="pill-tab" :class="{ active: tabClientes === 'lista' }" @click="tabClientes = 'lista'">
                Clientes
              </button>
              <button
                class="pill-tab"
                :class="{ active: tabClientes === 'nuevo' }"
                @click="tabClientes = 'nuevo'; errorClientes = ''; exitoClientes = ''"
              >
                Registrar nuevo cliente
              </button>
            </div>

            <div v-if="tabClientes === 'lista'" class="search-wrap">
              <input v-model="busquedaClientes" type="text" class="search-input" placeholder="Buscar cliente, cuenta o teléfono..." />
              <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="7" />
                <path d="M20 20l-3.5-3.5" />
              </svg>
            </div>

            <div v-else class="next-account-badge">
              Cuenta a asignar: <strong>{{ resumenClientes.siguiente_cuenta }}</strong>
            </div>
          </div>

          <div v-if="tabClientes === 'lista'" class="table-scroll">
            <div v-if="cargandoClientes" class="empty-msg">Cargando padrón de clientes...</div>
            <div v-else-if="clientesFiltrados.length === 0" class="empty-msg">
              No se encontraron clientes con ese criterio.
            </div>

            <table v-else>
              <thead>
                <tr>
                  <th>Cliente</th>
                  <th>No. Cuenta</th>
                  <th>Comunidad</th>
                  <th>Teléfono</th>
                  <th>Fecha de alta</th>
                  <th>Estado</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="cli in clientesFiltrados" :key="cli.id_contrato">
                  <td>
                    <div class="client-cell">
                      <div class="client-avatar">{{ obtenerIniciales(cli.nombre_completo) }}</div>
                      <div>
                        <div class="client-name">{{ cli.nombre_completo }}</div>
                        <div class="client-sub">{{ cli.correo_usuario }} · {{ cli.direccion_domicilio }}</div>
                      </div>
                    </div>
                  </td>
                  <td><span class="account-pill">{{ cli.numero_cuenta }}</span></td>
                  <td class="text-muted">{{ cli.comunidad }}</td>
                  <td class="text-muted">{{ cli.telefono }}</td>
                  <td class="text-muted">{{ cli.fecha_alta }}</td>
                  <td>
                    <span
                      class="status-pill"
                      :class="cli.estado_adeudo === 'Al corriente' || Number(cli.total_adeudado) <= 0 ? 'status-ok' : 'status-debt'"
                    >
                      <span class="pill-dot"></span>
                      {{ cli.estado_adeudo === 'Al corriente' || Number(cli.total_adeudado) <= 0 ? 'Al corriente' : 'Con adeudo' }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <form v-else class="client-form" @submit.prevent="registrarNuevoCliente">
            <div class="form-grid">
              <div class="form-field">
                <label for="cli-nombre">Nombre y apellidos *</label>
                <input id="cli-nombre" v-model="nuevoCliente.nombre_completo" type="text" placeholder="Ej. Pedro Sánchez Morales" required />
              </div>

              <div class="form-field">
                <label for="cli-correo">Correo o usuario *</label>
                <input id="cli-correo" v-model="nuevoCliente.correo_usuario" type="text" placeholder="Ej. pedro.sanchez@ejido.local" required />
              </div>

              <div class="form-field">
                <label for="cli-comunidad">Comunidad *</label>
                <select id="cli-comunidad" v-model.number="nuevoCliente.id_comunidad" required>
                  <option v-for="com in comunidades" :key="com.id_comunidad" :value="com.id_comunidad">
                    {{ com.nombre }}
                  </option>
                </select>
              </div>

              <div class="form-field">
                <label for="cli-tel">Teléfono</label>
                <input id="cli-tel" v-model="nuevoCliente.telefono" type="text" placeholder="Ej. 4811234567" />
              </div>

              <div class="form-field form-field-full">
                <label for="cli-dir">Domicilio de la toma</label>
                <input id="cli-dir" v-model="nuevoCliente.direccion_domicilio" type="text" placeholder="Ej. Calle Morelos #24, Ejido El Lobo" />
              </div>

              <div class="form-field">
                <label for="cli-pass">Contraseña de acceso *</label>
                <div class="pass-wrap">
                  <input
                    id="cli-pass"
                    v-model="nuevoCliente.password"
                    :type="mostrarPassCliente ? 'text' : 'password'"
                    placeholder="Mínimo 4 caracteres"
                    minlength="4"
                    required
                  />
                  <button type="button" class="toggle-pass-btn" @click="mostrarPassCliente = !mostrarPassCliente">
                    {{ mostrarPassCliente ? 'Ocultar' : 'Ver' }}
                  </button>
                </div>
              </div>

              <div class="form-field">
                <label for="cli-meses">Estado inicial de cuota</label>
                <select id="cli-meses" v-model.number="nuevoCliente.meses_adeudo_inicial">
                  <option :value="0">Al corriente ($0.00)</option>
                  <option :value="1">1 mes pendiente ($50.00)</option>
                  <option :value="2">2 meses pendientes ($100.00)</option>
                  <option :value="3">3 meses pendientes ($150.00)</option>
                </select>
              </div>
            </div>

            <div class="form-actions">
              <button type="button" class="btn-cancel" @click="tabClientes = 'lista'" :disabled="guardandoCliente">
                Cancelar
              </button>
              <button type="submit" class="btn-confirm" :disabled="guardandoCliente">
                {{ guardandoCliente ? 'Guardando registro...' : 'Registrar cliente' }}
              </button>
            </div>
          </form>
        </section>
      </template>

      <!-- ==================== MÓDULO 3: RECIBOS GENERADOS ==================== -->
      <template v-else-if="seccionActiva === 'recibos'">
        <section class="hero-header">
          <div class="hero-bg">
            <svg class="hero-waves" viewBox="0 0 1200 220" preserveAspectRatio="none">
              <path d="M0,160 C260,80 480,220 760,110 C980,25 1100,90 1200,50 L1200,220 L0,220 Z" fill="rgba(56, 189, 248, 0.16)" />
              <path d="M0,190 C320,120 620,240 900,140 C1060,85 1140,120 1200,95 L1200,220 L0,220 Z" fill="rgba(103, 232, 249, 0.18)" />
            </svg>
            <div class="hero-row-iot">
              <h1 class="hero-title">Recibos generados</h1>
              <span class="period-pill-hero">
                Periodo: <strong>{{ etiquetaPeriodoRecibos }}</strong>
              </span>
            </div>
          </div>

          <div class="kpi-grid kpi-grid-two">
            <div class="kpi-card kpi-cyan">
              <div class="kpi-icon-circle icon-cyan">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropRec1" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#bae6fd" />
                      <stop offset="45%" stop-color="#0ea5e9" />
                      <stop offset="100%" stop-color="#0284c7" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropRec1)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">Recibos en el periodo</div>
                <div class="kpi-value">{{ resumenRecibos.total_recibos }}</div>
                <div class="kpi-sub">
                  {{ etiquetaPeriodoRecibos }} · {{ resumenRecibos.total_recibos_historico || resumenRecibos.total_recibos }} en total histórico
                </div>
              </div>
            </div>

            <div class="kpi-card kpi-mint">
              <div class="kpi-icon-circle icon-mint">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropRec2" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#a7f3d0" />
                      <stop offset="45%" stop-color="#10b981" />
                      <stop offset="100%" stop-color="#047857" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropRec2)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">Recaudado en el periodo</div>
                <div class="kpi-value">${{ formatearDinero(resumenRecibos.monto_total_recaudado) }}</div>
                <div class="kpi-sub">correspondiente a {{ etiquetaPeriodoRecibos }}</div>
              </div>
            </div>
          </div>
        </section>

        <div v-if="errorRecibos" class="alert-error">{{ errorRecibos }}</div>

        <section class="table-card">
          <!-- Barra de filtro por Mes y Año -->
          <div class="period-filter-bar">
            <div class="period-selects">
              <div class="period-field">
                <label for="rec-mes">Mes</label>
                <select id="rec-mes" v-model="mesReciboSeleccionado" @change="cargarRecibos(false)">
                  <option value="todos">Todos los meses</option>
                  <option v-for="(nombre, idx) in NOMBRES_MESES" :key="nombre" :value="idx + 1">
                    {{ nombre }}
                  </option>
                </select>
              </div>

              <div class="period-field">
                <label for="rec-anio">Año</label>
                <select id="rec-anio" v-model="anioReciboSeleccionado" @change="cargarRecibos(false)">
                  <option value="todos">Todos los años</option>
                  <option v-for="anio in aniosDisponiblesRecibos" :key="anio" :value="anio">
                    {{ anio }}
                  </option>
                </select>
              </div>
            </div>

            <div class="period-quick-actions">
              <button type="button" class="btn-period-chip" @click="verRecibosMesActual">
                Mes actual
              </button>
              <button
                v-if="filtroPeriodoActivo"
                type="button"
                class="btn-period-chip btn-period-all"
                @click="verTodosLosRecibos"
              >
                Ver todo el historial
              </button>
            </div>
          </div>

          <div class="controls-bar">
            <div class="pill-tabs">
              <button class="pill-tab" :class="{ active: filtroMetodoRecibo === 'Todos' }" @click="filtroMetodoRecibo = 'Todos'">
                Todos los métodos
              </button>
              <button class="pill-tab" :class="{ active: filtroMetodoRecibo === 'Efectivo' }" @click="filtroMetodoRecibo = 'Efectivo'">
                Efectivo
              </button>
              <button class="pill-tab" :class="{ active: filtroMetodoRecibo === 'Transferencia' }" @click="filtroMetodoRecibo = 'Transferencia'">
                Transferencia
              </button>
            </div>

            <div class="search-wrap">
              <input v-model="busquedaRecibos" type="text" class="search-input" placeholder="Buscar folio, cliente o cuenta..." />
              <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="7" />
                <path d="M20 20l-3.5-3.5" />
              </svg>
            </div>
          </div>

          <div class="table-scroll">
            <div v-if="cargandoRecibos" class="empty-msg">Cargando recibos de {{ etiquetaPeriodoRecibos }}...</div>
            <div v-else-if="recibosFiltrados.length === 0" class="empty-msg empty-period">
              <p>No se encontraron recibos en <strong>{{ etiquetaPeriodoRecibos }}</strong> con ese criterio.</p>
              <button v-if="filtroPeriodoActivo" type="button" class="btn-period-chip btn-period-all" @click="verTodosLosRecibos">
                Mostrar todo el historial
              </button>
            </div>

            <table v-else>
              <thead>
                <tr>
                  <th>Cliente</th>
                  <th>No. Cuenta</th>
                  <th>Comunidad</th>
                  <th>Fecha de pago</th>
                  <th>Monto</th>
                  <th>Folio</th>
                  <th>Generar</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="rec in recibosFiltrados" :key="rec.id_recibo">
                  <td>
                    <div class="client-cell">
                      <div class="client-avatar">{{ obtenerIniciales(rec.nombre_completo) }}</div>
                      <div>
                        <div class="client-name">{{ rec.nombre_completo }}</div>
                        <div class="client-sub">{{ rec.concepto_pago }} · {{ rec.metodo_pago }}</div>
                      </div>
                    </div>
                  </td>
                  <td><span class="account-pill">{{ rec.numero_cuenta }}</span></td>
                  <td class="text-muted">{{ rec.comunidad }}</td>
                  <td class="text-muted">
                    <div>{{ rec.fecha_pago }}</div>
                    <div class="client-sub">{{ rec.hora_pago }} hrs</div>
                  </td>
                  <td class="amount-col">${{ formatearDinero(rec.monto_pagado) }}</td>
                  <td><span class="folio-pill">{{ rec.folio_recibo }}</span></td>
                  <td>
                    <button class="btn-print" @click="abrirVistaRecibo(rec)">
                      <svg class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 6 2 18 2 18 9" />
                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" />
                        <rect x="6" y="14" width="12" height="8" />
                      </svg>
                      Imprimir
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </template>

      <!-- ==================== MÓDULO 4: MEDIDORES IoT (BLOQUE 5) ==================== -->
      <template v-else>
        <section class="hero-header">
          <div class="hero-bg">
            <svg class="hero-waves" viewBox="0 0 1200 220" preserveAspectRatio="none">
              <path d="M0,160 C260,80 480,220 760,110 C980,25 1100,90 1200,50 L1200,220 L0,220 Z" fill="rgba(56, 189, 248, 0.16)" />
              <path d="M0,190 C320,120 620,240 900,140 C1060,85 1140,120 1200,95 L1200,220 L0,220 Z" fill="rgba(103, 232, 249, 0.18)" />
            </svg>
            <div class="hero-row-iot">
              <h1 class="hero-title">Medidores IoT y consumo</h1>
              <span class="live-indicator" :class="{ active: transmisionViva }">
                <span class="live-dot"></span>
                {{ transmisionViva ? 'Transmitiendo en vivo' : 'Escuchando API IoT' }}
              </span>
            </div>
          </div>

          <div class="kpi-grid">
            <div class="kpi-card kpi-cyan">
              <div class="kpi-icon-circle icon-cyan">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropIot1" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#bae6fd" />
                      <stop offset="45%" stop-color="#0ea5e9" />
                      <stop offset="100%" stop-color="#0284c7" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropIot1)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">CONSUMO TOTAL DEL MES</div>
                <div class="kpi-value">{{ formatearLitros(resumenMedidores.consumo_total_litros) }} L</div>
                <div class="kpi-sub">{{ resumenMedidores.total_medidores }} tomas monitoreadas</div>
              </div>
            </div>

            <div class="kpi-card kpi-coral">
              <div class="kpi-icon-circle icon-coral">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropIot2" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#fecaca" />
                      <stop offset="45%" stop-color="#f87171" />
                      <stop offset="100%" stop-color="#dc2626" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropIot2)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">Tomas excedidas</div>
                <div class="kpi-value">{{ resumenMedidores.tomas_excedidas }}</div>
                <div class="kpi-sub">superaron {{ formatearLitros(configMedidores.limite_litros_mes) }} L</div>
              </div>
            </div>

            <div class="kpi-card kpi-amber">
              <div class="kpi-icon-circle icon-amber">
                <svg viewBox="0 0 64 64" class="drop-svg">
                  <defs>
                    <radialGradient id="dropIot3" cx="35%" cy="30%" r="70%">
                      <stop offset="0%" stop-color="#fef08a" />
                      <stop offset="45%" stop-color="#f59e0b" />
                      <stop offset="100%" stop-color="#b45309" />
                    </radialGradient>
                  </defs>
                  <path d="M32 8 C32 8 14 29 14 42 C14 52 22 59 32 59 C42 59 50 52 50 42 C50 29 32 8 32 8 Z" fill="url(#dropIot3)" />
                  <ellipse cx="26" cy="36" rx="4.5" ry="8" fill="rgba(255,255,255,0.45)" transform="rotate(-18 26 36)" />
                </svg>
              </div>
              <div class="kpi-info">
                <div class="kpi-label">Recargos generados</div>
                <div class="kpi-value">${{ formatearDinero(resumenMedidores.recargos_totales) }}</div>
                <div class="kpi-sub">sumados automáticamente a adeudos</div>
              </div>
            </div>
          </div>
        </section>

        <div v-if="exitoMedidores" class="alert-success">{{ exitoMedidores }}</div>
        <div v-if="errorMedidores" class="alert-error">{{ errorMedidores }}</div>

        <!-- Barra de configuración de tarifa IoT + Switch de transmisión en vivo -->
        <section class="iot-config-card">
          <div class="iot-config-fields">
            <div class="iot-field">
              <label>Límite incluido en cuota base (Litros/mes)</label>
              <input v-model.number="configMedidores.limite_litros_mes" type="number" min="10" step="500" />
            </div>
            <div class="iot-field">
              <label>Tarifa extra por cada 1,000 L ($ MXN)</label>
              <input v-model.number="configMedidores.tarifa_por_mil_litros" type="number" min="0.5" step="0.5" />
            </div>
            <button class="btn-save-cfg" @click="guardarConfigMedidores" :disabled="guardandoConfig">
              {{ guardandoConfig ? 'Guardando...' : 'Guardar regla' }}
            </button>
          </div>

          <div class="iot-live-controls">
            <button
              class="btn-stream"
              :class="{ streaming: transmisionViva }"
              @click="toggleTransmisionViva"
            >
              {{ transmisionViva ? '⏹ Detener transmisión IoT' : '▶ Transmisión IoT en vivo' }}
            </button>
          </div>
        </section>

        <!-- Lista de medidores con barra de agua y controles de simulación -->
        <section class="table-card">
          <div class="controls-bar">
            <div>
              <h2 class="iot-subtitle">Medidores por toma domiciliaria</h2>
              <p class="iot-subnote">
                Inyecta consumo manual, activa la transmisión automática o ejecuta <code>simulador_iot.py</code> en consola.
              </p>
            </div>
            <div class="search-wrap">
              <input v-model="busquedaMedidores" type="text" class="search-input" placeholder="Buscar toma o habitante..." />
              <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="7" />
                <path d="M20 20l-3.5-3.5" />
              </svg>
            </div>
          </div>

          <div v-if="cargandoMedidores" class="empty-msg">Cargando telemetría desde MySQL...</div>
          <div v-else-if="medidoresFiltrados.length === 0" class="empty-msg">No se encontraron tomas.</div>

          <div v-else class="meter-grid">
            <article v-for="m in medidoresFiltrados" :key="m.id_contrato" class="meter-card">
              <div class="meter-top">
                <div class="client-cell">
                  <div class="client-avatar">{{ obtenerIniciales(m.nombre_completo) }}</div>
                  <div>
                    <div class="client-name">{{ m.nombre_completo }}</div>
                    <div class="client-sub">
                      <span class="account-pill">{{ m.numero_cuenta }}</span>
                      · {{ m.ultimo_origen }} ({{ m.ultima_lectura }})
                    </div>
                  </div>
                </div>
                <span class="status-pill" :class="claseConsumo(m.estado_consumo)">
                  <span class="pill-dot"></span>
                  {{ m.estado_consumo }}
                </span>
              </div>

              <!-- Barra de nivel de agua -->
              <div class="meter-progress-wrap">
                <div class="meter-numbers">
                  <strong>{{ formatearLitros(m.litros_acumulados) }} L</strong>
                  <span>de {{ formatearLitros(m.limite_litros_mes) }} L incluidos ({{ m.porcentaje }}%)</span>
                </div>
                <div class="progress-track">
                  <div
                    class="progress-fill"
                    :class="claseBarraConsumo(m.estado_consumo)"
                    :style="{ width: Math.min(100, m.porcentaje) + '%' }"
                  ></div>
                </div>
                <div class="meter-footer-info">
                  <span v-if="m.litros_excedente > 0" class="excess-alert">
                    Excedente: <strong>{{ formatearLitros(m.litros_excedente) }} L</strong> · Cargo extra:
                    <strong>+${{ formatearDinero(m.cargo_extra_total) }} MXN</strong>
                  </span>
                  <span v-else class="normal-note">
                    Disponible sin recargo: {{ formatearLitros(Math.max(0, m.limite_litros_mes - m.litros_acumulados)) }} L
                  </span>
                  <span class="adeudo-chip">Adeudo total: <strong>${{ formatearDinero(m.total_adeudado) }}</strong></span>
                </div>
              </div>

              <!-- Controles de inyección rápida de litros -->
              <div class="meter-actions">
                <button
                  class="btn-pulse"
                  :disabled="enviandoLecturaId === m.id_contrato"
                  @click="simularLectura(m, 1000)"
                >
                  +1,000 L
                </button>
                <button
                  class="btn-pulse"
                  :disabled="enviandoLecturaId === m.id_contrato"
                  @click="simularLectura(m, 3000)"
                >
                  +3,000 L
                </button>
                <button
                  class="btn-pulse btn-pulse-high"
                  :disabled="enviandoLecturaId === m.id_contrato"
                  @click="simularLectura(m, 5000)"
                >
                  +5,000 L
                </button>

                <div class="custom-liters">
                  <input
                    v-model="litrosPersonalizados[m.id_contrato]"
                    type="number"
                    min="1"
                    placeholder="Litros..."
                  />
                  <button
                    class="btn-send-custom"
                    :disabled="enviandoLecturaId === m.id_contrato || !litrosPersonalizados[m.id_contrato]"
                    @click="simularLectura(m, litrosPersonalizados[m.id_contrato], 'Inyección manual')"
                  >
                    Enviar
                  </button>
                </div>

                <button
                  class="btn-reset-meter"
                  :disabled="enviandoLecturaId === m.id_contrato"
                  @click="reiniciarMedidor(m)"
                  title="Reiniciar medidor del mes a 0 L"
                >
                  Reiniciar
                </button>
              </div>
            </article>
          </div>

          <!-- Feed de telemetría reciente -->
          <div class="telemetry-panel">
            <div class="telemetry-header">
              <strong>Registro de telemetría reciente (POST /api/registrar_consumo.php)</strong>
              <span>API Key externa: <code>UNIKA-IOT-2026</code></span>
            </div>
            <div v-if="eventosIoT.length === 0" class="telemetry-empty">
              Aún no se han recibido paquetes de telemetría. Presiona "+3,000 L" o inicia el simulador.
            </div>
            <div v-else class="telemetry-list">
              <div v-for="ev in eventosIoT" :key="ev.id_evento" class="telemetry-row">
                <span class="tel-time">{{ ev.hora_evento }}</span>
                <span class="account-pill">{{ ev.numero_cuenta }}</span>
                <span class="tel-user">{{ ev.nombre_completo }}</span>
                <strong class="tel-liters">+{{ formatearLitros(ev.litros_reportados) }} L</strong>
                <span class="tel-origin">{{ ev.origen }}</span>
              </div>
            </div>
          </div>
        </section>
      </template>
    </main>

    <!-- Modal de cobro por mes o abono libre -->
    <div v-if="cuentaACobrar" class="modal-overlay" @click.self="cerrarModalCobro">
      <div class="modal-card">
        <div class="modal-header">
          <h3>Registrar pago o abono</h3>
          <p class="modal-sub">
            <strong>{{ cuentaACobrar.nombre_completo }}</strong> ({{ cuentaACobrar.numero_cuenta }})
            · Adeudo actual: <strong>${{ formatearDinero(cuentaACobrar.total_adeudado) }}</strong>
          </p>
        </div>

        <div class="mode-switch">
          <button type="button" class="mode-btn" :class="{ active: tipoCobro === 'meses' }" @click="tipoCobro = 'meses'">
            Seleccionar mes(es)
          </button>
          <button type="button" class="mode-btn" :class="{ active: tipoCobro === 'abono' }" @click="tipoCobro = 'abono'">
            Abono libre
          </button>
        </div>

        <div v-if="tipoCobro === 'meses'" class="months-box">
          <div class="months-header">
            <span>Meses pendientes (${{ formatearDinero(cuentaACobrar.cuota_fija_aplicada) }}/mes)</span>
            <button type="button" class="link-all" @click="seleccionarTodosMeses">
              {{ mesesSeleccionados.length === mesesDisponibles.length ? 'Desmarcar todos' : 'Seleccionar todos' }}
            </button>
          </div>

          <label v-for="mes in mesesDisponibles" :key="mes" class="month-option">
            <input type="checkbox" :value="mes" v-model="mesesSeleccionados" />
            <span>{{ mes }}</span>
            <span class="month-price">${{ formatearDinero(cuentaACobrar.cuota_fija_aplicada) }}</span>
          </label>
        </div>

        <div v-else class="abono-box">
          <label class="modal-label">Cantidad a abonar ($ MXN)</label>
          <input
            v-model="montoAbonoLibre"
            type="number"
            min="1"
            :max="cuentaACobrar.total_adeudado"
            step="0.50"
            class="modal-input"
            placeholder="Ej. 50.00"
          />

          <label class="modal-label">Nota o mes de referencia (opcional)</label>
          <input v-model="notaAbono" type="text" class="modal-input" placeholder="Ej. Abono a cuenta de Octubre" />
        </div>

        <div class="modal-details">
          <div>
            <span>Monto a cobrar ahora:</span>
            <strong class="charge-now">${{ formatearDinero(montoACobrar) }}</strong>
          </div>
          <div>
            <span>Saldo restante después del pago:</span>
            <strong>${{ formatearDinero(saldoRestante) }}</strong>
          </div>
        </div>

        <label class="modal-label">Método de pago</label>
        <select v-model="metodoPago" class="modal-select">
          <option value="Efectivo">Efectivo en caja</option>
          <option value="Transferencia">Transferencia bancaria</option>
        </select>

        <div class="modal-actions">
          <button class="btn-cancel" @click="cerrarModalCobro" :disabled="procesandoPago">Cancelar</button>
          <button class="btn-confirm" @click="confirmarPago" :disabled="procesandoPago || montoACobrar <= 0">
            {{ procesandoPago ? 'Registrando...' : `Cobrar $${formatearDinero(montoACobrar)}` }}
          </button>
        </div>
      </div>
    </div>

    <!-- Modal de Vista Previa e Impresión de Recibo PDF -->
    <div v-if="reciboSeleccionado" class="modal-overlay" @click.self="cerrarVistaRecibo">
      <div class="receipt-modal">
        <div class="receipt-banner">
          <div>
            <div class="receipt-brand">UNIKA · Control claro del agua</div>
            <div class="receipt-community">Comité de Agua Potable · {{ reciboSeleccionado.comunidad }}</div>
          </div>
          <div class="receipt-folio-card">
            <span>FOLIO</span>
            <strong>{{ reciboSeleccionado.folio_recibo }}</strong>
          </div>
        </div>

        <div class="receipt-body">
          <div class="receipt-meta">
            <span>Emitido: <strong>{{ reciboSeleccionado.fecha_emision }}</strong></span>
            <span class="receipt-confirmed">✓ Pago confirmado</span>
          </div>

          <div class="receipt-info-grid">
            <div>
              <label>Titular</label>
              <strong>{{ reciboSeleccionado.nombre_completo }}</strong>
            </div>
            <div>
              <label>No. de Cuenta</label>
              <strong>{{ reciboSeleccionado.numero_cuenta }}</strong>
            </div>
            <div>
              <label>Teléfono</label>
              <span>{{ reciboSeleccionado.telefono }}</span>
            </div>
            <div>
              <label>Método de pago</label>
              <span>{{ reciboSeleccionado.metodo_pago }}</span>
            </div>
            <div class="receipt-span">
              <label>Domicilio</label>
              <span>{{ reciboSeleccionado.direccion_domicilio }}</span>
            </div>
            <div class="receipt-span">
              <label>Concepto</label>
              <strong>{{ reciboSeleccionado.concepto_pago }}</strong>
            </div>
          </div>

          <div class="receipt-total-bar">
            <span>Total pagado</span>
            <strong>${{ formatearDinero(reciboSeleccionado.monto_pagado) }} MXN</strong>
          </div>

          <div class="receipt-extra">
            <span>Atendido por: <strong>{{ reciboSeleccionado.cajero_nombre }}</strong></span>
            <span>
              Saldo actual de cuenta:
              <strong>
                {{
                  Number(reciboSeleccionado.saldo_actual_cuenta) > 0
                    ? `$${formatearDinero(reciboSeleccionado.saldo_actual_cuenta)}`
                    : '$0.00 (Al corriente)'
                }}
              </strong>
            </span>
          </div>

          <div class="modal-actions">
            <button class="btn-cancel" @click="cerrarVistaRecibo">Cerrar</button>
            <button class="btn-confirm" @click="imprimirRecibo(reciboSeleccionado)">
              Imprimir / Guardar PDF
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* Fondo acuático translúcido */
.water-backdrop {
  display: flex;
  min-height: 100vh;
  padding: 18px;
  gap: 22px;
  background:
    radial-gradient(circle at 18% 22%, rgba(255, 255, 255, 0.72) 0%, transparent 38%),
    radial-gradient(circle at 82% 18%, rgba(165, 243, 252, 0.65) 0%, transparent 42%),
    radial-gradient(circle at 74% 85%, rgba(103, 232, 249, 0.55) 0%, transparent 45%),
    radial-gradient(circle at 28% 82%, rgba(224, 242, 254, 0.75) 0%, transparent 40%),
    linear-gradient(135deg, #c2f0fb 0%, #99e2f5 48%, #b8effb 100%);
}

/* Sidebar oscuro flotante */
.sidebar {
  width: 240px;
  background: linear-gradient(180deg, #0d213d 0%, #09172c 60%, #0b1c36 100%);
  border-radius: 22px;
  padding: 24px 16px 20px;
  color: #ffffff;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  flex-shrink: 0;
  position: relative;
  overflow: hidden;
  box-shadow: 0 18px 36px rgba(8, 27, 51, 0.25);
}

.brand-row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 4px 6px 28px;
}

.logo-drop-wrap {
  width: 44px;
  height: 44px;
  display: flex;
  align-items: center;
  justify-content: center;
  filter: drop-shadow(0 0 10px rgba(6, 182, 212, 0.65));
}

.drop-svg {
  width: 100%;
  height: 100%;
}

.brand-text {
  display: flex;
  flex-direction: column;
  font-size: 1.15rem;
  font-weight: 700;
  line-height: 1.2;
  letter-spacing: -0.01em;
}

.sidebar-nav {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.nav-item {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 13px 16px;
  border: none;
  border-radius: 999px;
  background: transparent;
  color: #94a3b8;
  font-size: 0.96rem;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s ease;
}

.nav-item:hover {
  color: #ffffff;
  background: rgba(255, 255, 255, 0.06);
}

.nav-item.active {
  background: linear-gradient(90deg, #06b6d4 0%, #22d3ee 100%);
  color: #ffffff;
  font-weight: 600;
  box-shadow: 0 6px 18px rgba(6, 182, 212, 0.45);
}

.nav-icon {
  width: 20px;
  height: 20px;
  flex-shrink: 0;
}

.sidebar-waves {
  position: absolute;
  left: 0;
  bottom: 118px;
  width: 100%;
  height: 90px;
  pointer-events: none;
}

.sidebar-footer {
  position: relative;
  z-index: 2;
  padding-top: 16px;
  border-top: 1px solid rgba(255, 255, 255, 0.1);
}

.admin-profile {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 14px;
}

.admin-avatar {
  width: 34px;
  height: 34px;
  border-radius: 50%;
  background: linear-gradient(135deg, #38bdf8, #0284c7);
  color: #ffffff;
  font-size: 0.8rem;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.admin-name {
  font-size: 0.84rem;
  color: #e2e8f0;
  font-weight: 500;
  line-height: 1.25;
}

.btn-logout {
  width: 100%;
  padding: 9px;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid rgba(148, 163, 184, 0.35);
  color: #e2e8f0;
  font-size: 0.85rem;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s;
}

.btn-logout:hover {
  background: #ef4444;
  border-color: #ef4444;
  color: #ffffff;
}

/* Contenido principal */
.main-area {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 20px;
}

/* Hero Banner + KPIs */
.hero-header {
  position: relative;
  padding-bottom: 10px;
}

.hero-bg {
  position: relative;
  background: linear-gradient(120deg, #0b2447 0%, #104e75 55%, #1985a1 100%);
  border-radius: 22px;
  padding: 28px 32px 110px;
  overflow: hidden;
  box-shadow: 0 14px 30px rgba(11, 36, 71, 0.18);
}

.hero-waves {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  pointer-events: none;
}

.hero-row-iot {
  position: relative;
  z-index: 2;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
}

.hero-title {
  position: relative;
  z-index: 2;
  color: #ffffff;
  font-size: 2rem;
  font-weight: 700;
  letter-spacing: -0.02em;
}

.live-indicator {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: rgba(255, 255, 255, 0.14);
  border: 1px solid rgba(255, 255, 255, 0.25);
  color: #e0f2fe;
  padding: 6px 14px;
  border-radius: 999px;
  font-size: 0.8rem;
  font-weight: 600;
}

.live-indicator.active {
  background: rgba(16, 185, 129, 0.25);
  border-color: #6ee7b7;
  color: #d1fae5;
}

.live-dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: #38bdf8;
}

.live-indicator.active .live-dot {
  background: #34d399;
  box-shadow: 0 0 10px #34d399;
}

.kpi-grid {
  position: relative;
  z-index: 3;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 18px;
  margin-top: -86px;
  padding: 0 22px;
}

.kpi-grid-two {
  max-width: 720px;
}

.kpi-card {
  display: flex;
  align-items: center;
  gap: 18px;
  padding: 22px 24px;
  border-radius: 18px;
  background: rgba(255, 255, 255, 0.84);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  border: 1.5px solid rgba(255, 255, 255, 0.9);
  box-shadow: 0 12px 26px rgba(15, 23, 42, 0.09);
  position: relative;
  overflow: hidden;
}

.kpi-card::after {
  content: '';
  position: absolute;
  left: 16px;
  right: 16px;
  bottom: 0;
  height: 4px;
  border-radius: 4px 4px 0 0;
}

.kpi-coral::after { background: linear-gradient(90deg, #fda4af, #f87171); }
.kpi-mint::after { background: linear-gradient(90deg, #6ee7b7, #10b981); }
.kpi-cyan::after { background: linear-gradient(90deg, #7dd3fc, #0ea5e9); }
.kpi-amber::after { background: linear-gradient(90deg, #fde047, #f59e0b); }

.kpi-icon-circle {
  width: 64px;
  height: 64px;
  border-radius: 50%;
  padding: 11px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.icon-coral { background: radial-gradient(circle, rgba(254, 202, 202, 0.75), rgba(254, 226, 226, 0.35)); }
.icon-mint { background: radial-gradient(circle, rgba(167, 243, 208, 0.75), rgba(209, 250, 229, 0.35)); }
.icon-cyan { background: radial-gradient(circle, rgba(186, 230, 253, 0.8), rgba(224, 242, 254, 0.35)); }
.icon-amber { background: radial-gradient(circle, rgba(254, 240, 138, 0.85), rgba(254, 249, 195, 0.4)); }

.kpi-label { font-size: 0.86rem; font-weight: 700; color: #1e293b; margin-bottom: 4px; }
.kpi-value { font-size: 1.95rem; font-weight: 800; color: #0f172a; line-height: 1.1; margin-bottom: 4px; }
.kpi-sub { font-size: 0.8rem; color: #475569; }

/* Alertas */
.alert-success {
  background: rgba(220, 252, 231, 0.92);
  color: #166534;
  border: 1px solid #86efac;
  padding: 12px 16px;
  border-radius: 14px;
  font-size: 0.9rem;
  font-weight: 500;
}

.alert-row { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }

.btn-alert-receipt {
  background: #15803d;
  color: #ffffff;
  border: none;
  padding: 7px 14px;
  border-radius: 9px;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
}

.alert-error {
  background: rgba(254, 226, 226, 0.92);
  color: #991b1b;
  border: 1px solid #fca5a5;
  padding: 12px 16px;
  border-radius: 14px;
  font-size: 0.9rem;
}

/* Filtro de periodo (Mes y Año) en Recibos */
.period-pill-hero {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: rgba(255, 255, 255, 0.14);
  border: 1px solid rgba(255, 255, 255, 0.25);
  color: #e0f2fe;
  padding: 7px 15px;
  border-radius: 999px;
  font-size: 0.84rem;
}

.period-pill-hero strong {
  color: #ffffff;
}

.period-filter-bar {
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
  flex-wrap: wrap;
  gap: 14px;
  padding: 14px 16px;
  margin-bottom: 18px;
  border-radius: 16px;
  background: #f0f9ff;
  border: 1px solid #bae6fd;
}

.period-selects {
  display: flex;
  align-items: flex-end;
  flex-wrap: wrap;
  gap: 12px;
}

.period-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.period-field label {
  font-size: 0.74rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #0369a1;
}

.period-field select {
  min-width: 165px;
  padding: 9px 12px;
  border-radius: 10px;
  border: 1.5px solid #cbd5e1;
  background: #ffffff;
  color: #0f172a;
  font-size: 0.88rem;
  font-weight: 600;
  outline: none;
  cursor: pointer;
}

.period-field select:focus {
  border-color: #06b6d4;
  box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.15);
}

.period-quick-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.btn-period-chip {
  padding: 9px 14px;
  border-radius: 10px;
  border: 1px solid #7dd3fc;
  background: #ffffff;
  color: #0369a1;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.18s ease;
}

.btn-period-chip:hover {
  background: #0284c7;
  color: #ffffff;
  border-color: #0284c7;
}

.btn-period-all {
  background: #0d213d;
  border-color: #0d213d;
  color: #ffffff;
}

.btn-period-all:hover {
  background: #125b78;
  border-color: #125b78;
}

.empty-period {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 10px;
}

/* Barra de configuración IoT */
.iot-config-card {
  background: rgba(255, 255, 255, 0.9);
  backdrop-filter: blur(12px);
  border-radius: 18px;
  padding: 16px 22px;
  border: 1px solid rgba(255, 255, 255, 0.95);
  box-shadow: 0 10px 24px rgba(15, 23, 42, 0.06);
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
  flex-wrap: wrap;
  gap: 16px;
}

.iot-config-fields {
  display: flex;
  align-items: flex-end;
  flex-wrap: wrap;
  gap: 14px;
}

.iot-field label {
  display: block;
  font-size: 0.78rem;
  font-weight: 600;
  color: #475569;
  margin-bottom: 5px;
}

.iot-field input {
  width: 170px;
  padding: 9px 12px;
  border: 1.5px solid #cbd5e1;
  border-radius: 10px;
  background: #f8fafc;
  font-size: 0.9rem;
  font-weight: 600;
  color: #0f172a;
  outline: none;
}

.iot-field input:focus {
  border-color: #06b6d4;
  background: #ffffff;
}

.btn-save-cfg {
  padding: 10px 16px;
  border-radius: 10px;
  border: none;
  background: #0d213d;
  color: #ffffff;
  font-size: 0.84rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-save-cfg:hover {
  background: #125b78;
}

.btn-stream {
  padding: 11px 18px;
  border-radius: 12px;
  border: none;
  background: linear-gradient(90deg, #06b6d4 0%, #0284c7 100%);
  color: #ffffff;
  font-size: 0.88rem;
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 6px 16px rgba(6, 182, 212, 0.35);
}

.btn-stream.streaming {
  background: linear-gradient(90deg, #ef4444 0%, #dc2626 100%);
  box-shadow: 0 6px 16px rgba(239, 68, 68, 0.35);
}

/* Tarjeta principal */
.table-card {
  background: rgba(255, 255, 255, 0.92);
  backdrop-filter: blur(12px);
  border-radius: 22px;
  padding: 24px 26px;
  border: 1px solid rgba(255, 255, 255, 0.95);
  box-shadow: 0 16px 34px rgba(15, 23, 42, 0.08);
  flex: 1;
}

.controls-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 14px;
  margin-bottom: 22px;
}

.iot-subtitle { font-size: 1.12rem; font-weight: 700; color: #0f172a; }
.iot-subnote { font-size: 0.82rem; color: #64748b; margin-top: 2px; }
.iot-subnote code { background: #e0f2fe; color: #0369a1; padding: 2px 6px; border-radius: 6px; font-weight: 600; }

/* Grid de medidores */
.meter-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(360px, 1fr));
  gap: 16px;
  margin-bottom: 24px;
}

.meter-card {
  background: #f8fafc;
  border: 1.5px solid #e2e8f0;
  border-radius: 18px;
  padding: 18px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.meter-top {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 10px;
}

.meter-progress-wrap {
  display: flex;
  flex-direction: column;
  gap: 7px;
}

.meter-numbers {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  font-size: 0.84rem;
  color: #475569;
}

.meter-numbers strong {
  font-size: 1.15rem;
  color: #0b2447;
}

.progress-track {
  width: 100%;
  height: 12px;
  background: #e2e8f0;
  border-radius: 999px;
  overflow: hidden;
}

.progress-fill {
  height: 100%;
  border-radius: 999px;
  transition: width 0.45s ease, background 0.3s ease;
}

.bar-cyan { background: linear-gradient(90deg, #06b6d4, #22d3ee); }
.bar-amber { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
.bar-red { background: linear-gradient(90deg, #ef4444, #f87171); }

.meter-footer-info {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  font-size: 0.79rem;
}

.excess-alert { color: #b91c1c; }
.normal-note { color: #475569; }
.adeudo-chip { background: #e0f2fe; color: #0369a1; padding: 3px 9px; border-radius: 8px; }

.meter-actions {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 7px;
  padding-top: 4px;
  border-top: 1px dashed #cbd5e1;
}

.btn-pulse {
  padding: 6px 11px;
  border-radius: 8px;
  border: 1px solid #bae6fd;
  background: #e0f2fe;
  color: #0369a1;
  font-size: 0.78rem;
  font-weight: 700;
  cursor: pointer;
}

.btn-pulse:hover:not(:disabled) {
  background: #0284c7;
  color: #ffffff;
  border-color: #0284c7;
}

.btn-pulse-high {
  background: #fef3c7;
  border-color: #fde68a;
  color: #b45309;
}

.btn-pulse-high:hover:not(:disabled) {
  background: #f59e0b;
  color: #ffffff;
  border-color: #f59e0b;
}

.custom-liters {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.custom-liters input {
  width: 78px;
  padding: 6px 8px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  font-size: 0.78rem;
  outline: none;
}

.btn-send-custom {
  padding: 6px 10px;
  border-radius: 8px;
  border: none;
  background: #0d213d;
  color: #ffffff;
  font-size: 0.78rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-send-custom:disabled { opacity: 0.45; cursor: not-allowed; }

.btn-reset-meter {
  margin-left: auto;
  padding: 6px 10px;
  border-radius: 8px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #64748b;
  font-size: 0.76rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-reset-meter:hover {
  border-color: #ef4444;
  color: #b91c1c;
}

/* Panel de telemetría reciente */
.telemetry-panel {
  background: #0b1c36;
  color: #e2e8f0;
  border-radius: 16px;
  padding: 16px 18px;
}

.telemetry-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  font-size: 0.84rem;
  margin-bottom: 12px;
  color: #bae6fd;
}

.telemetry-header code {
  background: rgba(255, 255, 255, 0.14);
  color: #67e8f9;
  padding: 2px 8px;
  border-radius: 6px;
}

.telemetry-empty {
  font-size: 0.84rem;
  color: #94a3b8;
  padding: 8px 0;
}

.telemetry-list {
  display: flex;
  flex-direction: column;
  gap: 7px;
  max-height: 210px;
  overflow-y: auto;
}

.telemetry-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  background: rgba(255, 255, 255, 0.05);
  padding: 7px 11px;
  border-radius: 10px;
  font-size: 0.82rem;
}

.tel-time { font-family: monospace; color: #67e8f9; }
.tel-user { color: #f8fafc; font-weight: 500; }
.tel-liters { color: #34d399; margin-left: auto; }
.tel-origin { color: #94a3b8; font-size: 0.76rem; }

/* Controles de pestañas y tablas */
.pill-tabs { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }

.pill-tab {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  background: transparent;
  border: none;
  padding: 9px 16px;
  border-radius: 999px;
  font-size: 0.88rem;
  font-weight: 500;
  color: #334155;
  cursor: pointer;
  transition: all 0.18s ease;
}

.pill-tab:hover { background: #e0f2fe; color: #0c4a6e; }

.pill-tab.active {
  background: linear-gradient(90deg, #125b78, #1a7a9b);
  color: #ffffff;
  font-weight: 600;
  box-shadow: 0 4px 12px rgba(18, 91, 120, 0.28);
}

.tab-badge { background: #f59e0b; color: #ffffff; font-size: 0.72rem; font-weight: 700; padding: 2px 7px; border-radius: 999px; }
.pill-tab.active .tab-badge { background: rgba(255, 255, 255, 0.25); }

.next-account-badge { background: #e0f2fe; color: #0c4a6e; border: 1px solid #bae6fd; padding: 8px 14px; border-radius: 999px; font-size: 0.84rem; }

.search-wrap { position: relative; min-width: 250px; }

.search-input {
  width: 100%;
  padding: 10px 38px 10px 16px;
  border-radius: 999px;
  border: 1px solid #cbd5e1;
  background: #f1f5f9;
  font-size: 0.86rem;
  color: #0f172a;
  outline: none;
  transition: all 0.2s;
}

.search-input:focus { background: #ffffff; border-color: #06b6d4; box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.15); }
.search-icon { position: absolute; right: 13px; top: 50%; transform: translateY(-50%); width: 17px; height: 17px; color: #64748b; pointer-events: none; }

.table-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 0.88rem; }
th { text-align: left; padding: 12px 10px; color: #1e293b; font-weight: 700; border-bottom: 1.5px solid #e2e8f0; }
td { padding: 15px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
tbody tr:hover { background-color: rgba(224, 242, 254, 0.35); }

.client-cell { display: flex; align-items: center; gap: 12px; }
.client-avatar {
  width: 38px; height: 38px; border-radius: 50%;
  background: linear-gradient(135deg, #bae6fd, #a5f3fc); color: #0369a1;
  font-size: 0.82rem; font-weight: 700; display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.client-name { font-weight: 700; color: #0f172a; }
.client-sub { font-size: 0.78rem; color: #64748b; margin-top: 2px; }
.abono-hint { color: #b45309; font-weight: 600; }
.excess-hint { color: #b91c1c; font-weight: 600; }

.account-pill { display: inline-block; padding: 4px 10px; border-radius: 8px; background: #e2e8f0; color: #334155; font-weight: 600; font-size: 0.78rem; }
.folio-pill { display: inline-block; padding: 5px 11px; border-radius: 8px; background: #e0f2fe; color: #0369a1; font-family: monospace; font-weight: 700; font-size: 0.84rem; }
.text-muted { color: #334155; }
.amount-col { font-weight: 800; color: #0f172a; }

.status-pill { display: inline-flex; align-items: center; gap: 7px; padding: 6px 13px; border-radius: 999px; font-size: 0.8rem; font-weight: 600; white-space: nowrap; }
.pill-dot { width: 8px; height: 8px; border-radius: 50%; }
.status-ok { background: #dcfce7; color: #15803d; }
.status-ok .pill-dot { background: #22c55e; }
.status-debt { background: #fee2e2; color: #b91c1c; }
.status-debt .pill-dot { background: #ef4444; }
.status-pending { background: #fef3c7; color: #b45309; }
.status-pending .pill-dot { background: #f59e0b; }

.btn-cobrar {
  background: linear-gradient(90deg, #06b6d4 0%, #22d3ee 100%);
  color: #ffffff; border: none; padding: 9px 16px; border-radius: 10px;
  font-size: 0.83rem; font-weight: 600; cursor: pointer;
  box-shadow: 0 6px 14px rgba(6, 182, 212, 0.35); transition: transform 0.15s, box-shadow 0.15s;
}
.btn-cobrar:hover { transform: translateY(-1px); box-shadow: 0 8px 18px rgba(6, 182, 212, 0.45); }

.btn-print {
  display: inline-flex; align-items: center; gap: 7px;
  background: linear-gradient(90deg, #0d213d 0%, #125b78 100%);
  color: #ffffff; border: none; padding: 8px 14px; border-radius: 10px;
  font-size: 0.82rem; font-weight: 600; cursor: pointer;
  box-shadow: 0 5px 12px rgba(13, 33, 61, 0.22); transition: transform 0.15s, box-shadow 0.15s;
}
.btn-print:hover { transform: translateY(-1px); background: linear-gradient(90deg, #06b6d4 0%, #0284c7 100%); }
.btn-icon { width: 15px; height: 15px; }
.btn-liquidado { display: inline-block; padding: 8px 16px; border-radius: 10px; background: #e2e8f0; color: #94a3b8; font-size: 0.82rem; font-weight: 600; }

/* Formulario de registro de clientes */
.client-form { max-width: 780px; padding-top: 6px; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px 20px; margin-bottom: 22px; }
.form-field-full { grid-column: 1 / -1; }
.form-field label { display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 6px; }
.form-field input, .form-field select { width: 100%; padding: 11px 13px; border: 1.5px solid #cbd5e1; border-radius: 12px; background: #f8fafc; font-size: 0.9rem; color: #0f172a; outline: none; }
.form-field input:focus, .form-field select:focus { background: #ffffff; border-color: #06b6d4; box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.15); }
.pass-wrap { position: relative; display: flex; align-items: center; }
.pass-wrap input { padding-right: 68px; }
.toggle-pass-btn { position: absolute; right: 12px; background: none; border: none; color: #0284c7; font-size: 0.78rem; font-weight: 600; cursor: pointer; }
.form-actions { display: flex; justify-content: flex-end; gap: 12px; }
.empty-msg { padding: 2rem 0; color: #64748b; }

/* Modales */
.modal-overlay { position: fixed; inset: 0; background: rgba(8, 27, 51, 0.55); backdrop-filter: blur(4px); display: flex; align-items: center; justify-content: center; z-index: 50; padding: 16px; }
.modal-card { background: #ffffff; width: 100%; max-width: 460px; padding: 24px; border-radius: 20px; box-shadow: 0 20px 45px rgba(8, 27, 51, 0.3); }
.modal-header h3 { font-size: 1.25rem; color: #0f172a; margin-bottom: 4px; }
.modal-sub { font-size: 0.88rem; color: #475569; margin-bottom: 16px; }
.mode-switch { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; background: #f1f5f9; padding: 4px; border-radius: 12px; margin-bottom: 16px; }
.mode-btn { padding: 8px; border: none; background: transparent; border-radius: 9px; font-size: 0.85rem; font-weight: 600; color: #64748b; cursor: pointer; }
.mode-btn.active { background: #ffffff; color: #0c4a6e; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08); }
.months-box { border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px; margin-bottom: 14px; max-height: 190px; overflow-y: auto; }
.months-header { display: flex; justify-content: space-between; align-items: center; font-size: 0.8rem; color: #64748b; margin-bottom: 8px; }
.link-all { background: none; border: none; color: #0284c7; font-size: 0.8rem; font-weight: 600; cursor: pointer; }
.month-option { display: flex; align-items: center; gap: 10px; padding: 7px 6px; border-radius: 8px; cursor: pointer; font-size: 0.9rem; }
.month-option:hover { background-color: #f0f9ff; }
.month-price { margin-left: auto; font-weight: 700; color: #0f172a; }
.abono-box { margin-bottom: 14px; }
.modal-input, .modal-select { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; margin-bottom: 12px; font-size: 0.9rem; outline: none; }
.modal-details { background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 12px; padding: 12px 14px; margin-bottom: 14px; display: flex; flex-direction: column; gap: 6px; font-size: 0.9rem; }
.modal-details div { display: flex; justify-content: space-between; }
.charge-now { color: #0284c7; font-size: 1rem; }
.modal-label { display: block; font-size: 0.84rem; font-weight: 600; color: #334155; margin-bottom: 5px; }
.modal-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 6px; }
.btn-cancel { padding: 9px 16px; background: #f1f5f9; border: 1px solid #cbd5e1; color: #334155; border-radius: 10px; font-weight: 600; cursor: pointer; }
.btn-confirm { padding: 9px 18px; background: linear-gradient(90deg, #06b6d4 0%, #0284c7 100%); color: #ffffff; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; box-shadow: 0 6px 14px rgba(2, 132, 199, 0.3); }
.btn-confirm:disabled { opacity: 0.5; cursor: not-allowed; }

/* Modal Vista Previa de Recibo */
.receipt-modal { background: #ffffff; width: 100%; max-width: 560px; border-radius: 22px; overflow: hidden; box-shadow: 0 24px 55px rgba(8, 27, 51, 0.35); }
.receipt-banner { background: linear-gradient(120deg, #0b2447 0%, #104e75 55%, #1985a1 100%); color: #ffffff; padding: 22px 24px; display: flex; justify-content: space-between; align-items: center; gap: 14px; }
.receipt-brand { font-size: 1.15rem; font-weight: 800; }
.receipt-community { font-size: 0.8rem; color: #bae6fd; margin-top: 3px; }
.receipt-folio-card { background: rgba(255, 255, 255, 0.14); border: 1px solid rgba(255, 255, 255, 0.25); border-radius: 12px; padding: 8px 14px; text-align: right; flex-shrink: 0; }
.receipt-folio-card span { display: block; font-size: 0.68rem; letter-spacing: 0.08em; color: #bae6fd; }
.receipt-folio-card strong { font-family: monospace; font-size: 1rem; color: #ffffff; }
.receipt-body { padding: 22px 24px; }
.receipt-meta { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 0.85rem; color: #334155; margin-bottom: 16px; }
.receipt-confirmed { background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 999px; font-size: 0.78rem; font-weight: 700; }
.receipt-info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 14px 16px; margin-bottom: 16px; font-size: 0.88rem; }
.receipt-info-grid label { display: block; font-size: 0.74rem; color: #64748b; margin-bottom: 2px; }
.receipt-span { grid-column: 1 / -1; }
.receipt-total-bar { display: flex; justify-content: space-between; align-items: center; background: #0b2447; color: #ffffff; padding: 14px 18px; border-radius: 14px; margin-bottom: 14px; }
.receipt-total-bar span { font-size: 0.88rem; color: #bae6fd; font-weight: 600; }
.receipt-total-bar strong { font-size: 1.35rem; font-weight: 800; }
.receipt-extra { display: flex; flex-direction: column; gap: 4px; font-size: 0.82rem; color: #475569; background: #f0f9ff; border-left: 3px solid #06b6d4; padding: 10px 12px; border-radius: 8px; margin-bottom: 18px; }

@media (max-width: 720px) {
  .form-grid, .receipt-info-grid, .meter-grid { grid-template-columns: 1fr; }
}
</style>
