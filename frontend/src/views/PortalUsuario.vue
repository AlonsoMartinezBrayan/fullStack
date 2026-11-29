<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'

const router = useRouter()
const seccion = ref('inicio') // 'inicio' | 'pagos' | 'recibos'
const cargando = ref(true)
const error = ref('')
const reciboSeleccionado = ref(null)

const perfil = ref({
  nombre_completo: 'Usuario',
  correo_usuario: '',
  telefono: '',
  comunidad: 'Ejido El Lobo y Anexas',
  numero_cuenta: 'TOMA-000',
  direccion_domicilio: '',
  estado_toma: 'Activa',
  periodo_mes: '',
  meses_acumulados: 0,
  cuota_fija_aplicada: 50,
  total_adeudado: 0,
  total_abonado: 0,
  es_abono_parcial: false,
  estado_adeudo: 'Al corriente',
  total_pagos: 0,
  total_pagado_historico: 0
})

const consumo = ref({
  litros_acumulados: 0,
  limite_litros_mes: 10000,
  tarifa_por_mil_litros: 5,
  porcentaje: 0,
  litros_excedente: 0,
  cargo_extra_total: 0,
  estado_consumo: 'Normal',
  ultima_lectura: 'Sin lecturas registradas'
})

const pagos = ref([])
const mesFiltro = ref('todos')
const anioFiltro = ref(new Date().getFullYear())

const NOMBRES_MESES = [
  'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
  'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'
]

const aniosDisponibles = computed(() => {
  const set = new Set([new Date().getFullYear()])
  for (const p of pagos.value) {
    if (p.anio_pago) set.add(Number(p.anio_pago))
  }
  return Array.from(set).sort((a, b) => b - a)
})

const pagosFiltrados = computed(() => {
  return pagos.value.filter((p) => {
    const okAnio = anioFiltro.value === 'todos' || Number(p.anio_pago) === Number(anioFiltro.value)
    const okMes = mesFiltro.value === 'todos' || Number(p.mes_pago) === Number(mesFiltro.value)
    return okAnio && okMes
  })
})

const etiquetaPeriodo = computed(() => {
  const m = mesFiltro.value
  const y = anioFiltro.value
  if (m !== 'todos' && y !== 'todos') return `${NOMBRES_MESES[Number(m) - 1]} ${y}`
  if (m !== 'todos') return `${NOMBRES_MESES[Number(m) - 1]} (todos los años)`
  if (y !== 'todos') return `Año ${y}`
  return 'Todo el historial'
})

function limpiarFiltroPeriodo() {
  mesFiltro.value = 'todos'
  anioFiltro.value = 'todos'
}

function obtenerIniciales(nombre) {
  if (!nombre) return 'US'
  const partes = nombre.trim().split(/\s+/)
  if (partes.length === 1) return partes[0].slice(0, 2).toUpperCase()
  return (partes[0][0] + partes[1][0]).toUpperCase()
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

function escaparHtml(texto) {
  return String(texto ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;')
}

const claseEstado = computed(() => {
  if (perfil.value.estado_adeudo === 'Al corriente') return 'status-ok'
  if (perfil.value.estado_adeudo === 'Abono parcial') return 'status-pending'
  return 'status-debt'
})

const claseConsumo = computed(() => {
  if (consumo.value.estado_consumo === 'Excedido') return 'status-debt'
  if (consumo.value.estado_consumo === 'Cerca del límite') return 'status-pending'
  return 'status-ok'
})

const claseBarra = computed(() => {
  if (consumo.value.estado_consumo === 'Excedido') return 'bar-red'
  if (consumo.value.estado_consumo === 'Cerca del límite') return 'bar-amber'
  return 'bar-cyan'
})

async function cargarPortal() {
  cargando.value = true
  error.value = ''
  try {
    const res = await fetch('/api/portal_usuario.php')
    if (res.status === 401) {
      router.push('/login')
      return
    }
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo cargar tu información')
    }

    if (Number(data.perfil?.id_rol) === 1) {
      router.push('/dashboard')
      return
    }

    perfil.value = data.perfil
    if (data.consumo) {
      consumo.value = data.consumo
    }
    pagos.value = data.pagos || []
    if (pagos.value.length > 0) {
      const hayEnActual = pagos.value.some((p) => Number(p.anio_pago) === Number(anioFiltro.value))
      if (!hayEnActual && pagos.value[0].anio_pago) {
        anioFiltro.value = Number(pagos.value[0].anio_pago)
      }
    }
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}

async function cerrarSesion() {
  await fetch('/api/logout.php', { method: 'POST' })
  router.push('/login')
}

function abrirRecibo(item) {
  reciboSeleccionado.value = item
}

function cerrarRecibo() {
  reciboSeleccionado.value = null
}

function imprimirRecibo(recibo) {
  if (!recibo) return
  const ventana = window.open('', '_blank', 'width=840,height=920')
  if (!ventana) {
    error.value = 'Tu navegador bloqueó la ventana de impresión. Permite ventanas emergentes para guardar el PDF.'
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
    .brand h1 { font-size: 22px; font-weight: 800; }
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
    td { padding: 14px 12px; font-size: 13.5px; border-bottom: 1px solid #e2e8f0; }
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
      .sheet { box-shadow: none; }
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
        <strong>Estado actual de la cuenta:</strong> ${escaparHtml(saldoTexto)}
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

onMounted(cargarPortal)
</script>

<template>
  <div class="portal-backdrop">
    <!-- Barra de navegación superior -->
    <header class="portal-topbar">
      <div class="brand-cluster">
        <div class="logo-drop-wrap">
          <svg viewBox="0 0 64 64" class="drop-svg">
            <defs>
              <radialGradient id="portalDropGrad" cx="35%" cy="30%" r="70%">
                <stop offset="0%" stop-color="#a5f3fc" />
                <stop offset="45%" stop-color="#06b6d4" />
                <stop offset="100%" stop-color="#0369a1" />
              </radialGradient>
            </defs>
            <path
              d="M32 6 C32 6 12 28 12 42 C12 53 21 60 32 60 C43 60 52 53 52 42 C52 28 32 6 32 6 Z"
              fill="url(#portalDropGrad)"
            />
            <ellipse cx="25" cy="36" rx="5" ry="9" fill="rgba(255,255,255,0.45)" transform="rotate(-18 25 36)" />
          </svg>
        </div>
        <div>
          <div class="brand-name">UNIKA</div>
          <div class="brand-sub">Portal del Habitante</div>
        </div>
      </div>

      <nav class="top-nav">
        <button class="top-link" :class="{ active: seccion === 'inicio' }" @click="seccion = 'inicio'">
          Inicio
        </button>
        <button class="top-link" :class="{ active: seccion === 'pagos' }" @click="seccion = 'pagos'">
          Pagos
        </button>
        <button class="top-link" :class="{ active: seccion === 'recibos' }" @click="seccion = 'recibos'">
          Recibos
        </button>
      </nav>

      <div class="user-cluster">
        <div class="user-chip">
          <span class="user-avatar">{{ obtenerIniciales(perfil.nombre_completo) }}</span>
          <span class="user-account">{{ perfil.numero_cuenta }}</span>
        </div>
        <button class="btn-logout" @click="cerrarSesion">Cerrar sesión</button>
      </div>
    </header>

    <div v-if="error" class="alert-error">{{ error }}</div>

    <!-- Contenido dividido -->
    <main class="portal-shell">
      <aside class="portal-info-panel">
        <svg class="panel-waves" viewBox="0 0 600 220" preserveAspectRatio="none">
          <path
            d="M0,145 C140,85 260,195 410,120 C500,75 555,105 600,85 L600,220 L0,220 Z"
            fill="rgba(56, 189, 248, 0.14)"
          />
          <path
            d="M0,175 C180,125 320,215 470,150 C535,122 575,138 600,126 L600,220 L0,220 Z"
            fill="rgba(103, 232, 249, 0.16)"
          />
        </svg>

        <div class="info-top">
          <h1>Control claro del agua<br />para cada comunidad.</h1>
          <p class="info-desc">
            Sistema de gestión y control de pagos del servicio de agua para los ejidos de la
            delegación Álvaro Obregón.
          </p>
        </div>

        <div class="account-summary-card">
          <div class="summary-header">
            <span>MI TOMA DE AGUA</span>
            <span class="status-pill" :class="claseEstado">
              <span class="pill-dot"></span>
              {{ perfil.estado_adeudo }}
            </span>
          </div>

          <div class="summary-grid">
            <div>
              <label>Número de cuenta</label>
              <strong>{{ perfil.numero_cuenta }}</strong>
            </div>
            <div>
              <label>Comunidad</label>
              <strong>{{ perfil.comunidad }}</strong>
            </div>
            <div class="span-2">
              <label>Domicilio</label>
              <span>{{ perfil.direccion_domicilio }}</span>
            </div>
            <div>
              <label>Saldo pendiente</label>
              <strong class="saldo-big">${{ formatearDinero(perfil.total_adeudado) }}</strong>
            </div>
            <div>
              <label>Consumo del mes</label>
              <strong>{{ formatearLitros(consumo.litros_acumulados) }} L</strong>
            </div>
          </div>
        </div>
      </aside>

      <!-- Panel derecho -->
      <section class="portal-main-panel">
        <div v-if="cargando" class="empty-state">Cargando tu información desde MySQL...</div>

        <!-- ==================== VISTA 1: INICIO ==================== -->
        <div v-else-if="seccion === 'inicio'" class="welcome-view">
          <div class="welcome-eyebrow">Consulta ciudadana en tiempo real</div>
          <h2 class="welcome-big">¡BIENVENIDO!</h2>
          <p class="welcome-user">{{ perfil.nombre_completo }}</p>

          <div class="mini-kpi-grid">
            <div class="mini-kpi kpi-red">
              <span class="mini-label">Saldo por pagar</span>
              <strong class="mini-val">${{ formatearDinero(perfil.total_adeudado) }}</strong>
              <span class="mini-sub">
                {{
                  Number(perfil.total_adeudado) > 0
                    ? `${perfil.meses_acumulados} mes(es) pendiente(s)`
                    : 'Sin adeudos pendientes'
                }}
              </span>
            </div>

            <div class="mini-kpi kpi-blue">
              <span class="mini-label">Pagos registrados</span>
              <strong class="mini-val">{{ perfil.total_pagos }}</strong>
              <span class="mini-sub">
                Total pagado: ${{ formatearDinero(perfil.total_pagado_historico) }}
              </span>
            </div>

            <div class="mini-kpi kpi-green">
              <span class="mini-label">Cuota mensual</span>
              <strong class="mini-val">${{ formatearDinero(perfil.cuota_fija_aplicada) }}</strong>
              <span class="mini-sub">Incluye {{ formatearLitros(consumo.limite_litros_mes) }} L</span>
            </div>
          </div>

          <!-- Tarjeta de Medidor IoT del Habitante -->
          <div class="citizen-meter-card">
            <div class="citizen-meter-top">
              <div>
                <strong>Mi medidor automático (consumo del mes)</strong>
                <span>Última lectura: {{ consumo.ultima_lectura }}</span>
              </div>
              <span class="status-pill" :class="claseConsumo">
                <span class="pill-dot"></span>
                {{ consumo.estado_consumo }}
              </span>
            </div>

            <div class="citizen-meter-nums">
              <strong>{{ formatearLitros(consumo.litros_acumulados) }} L</strong>
              <span>de {{ formatearLitros(consumo.limite_litros_mes) }} L incluidos ({{ consumo.porcentaje }}%)</span>
            </div>

            <div class="progress-track">
              <div
                class="progress-fill"
                :class="claseBarra"
                :style="{ width: Math.min(100, consumo.porcentaje) + '%' }"
              ></div>
            </div>

            <p v-if="consumo.litros_excedente > 0" class="citizen-meter-note excess">
              Superaste el límite por <strong>{{ formatearLitros(consumo.litros_excedente) }} L</strong>.
              Cargo extra aplicado a tu cuenta: <strong>+${{ formatearDinero(consumo.cargo_extra_total) }} MXN</strong>.
            </p>
            <p v-else class="citizen-meter-note">
              Te quedan <strong>{{ formatearLitros(Math.max(0, consumo.limite_litros_mes - consumo.litros_acumulados)) }} L</strong>
              disponibles dentro de tu cuota base mensual (${{ formatearDinero(consumo.tarifa_por_mil_litros) }} por cada 1,000 L extra).
            </p>
          </div>

          <div class="cta-row">
            <button class="btn-cta" @click="seccion = 'pagos'">Ir a mis pagos</button>
            <button class="btn-secondary" @click="seccion = 'recibos'">Ver mis recibos</button>
          </div>
        </div>

        <!-- ==================== VISTA 2: MIS PAGOS ==================== -->
        <div v-else-if="seccion === 'pagos'" class="table-view">
          <div class="section-head">
            <div>
              <h2>Mis pagos</h2>
              <p>Movimientos de {{ etiquetaPeriodo }} · Cuenta {{ perfil.numero_cuenta }}.</p>
            </div>
            <span class="count-chip">{{ pagosFiltrados.length }} movimiento(s)</span>
          </div>

          <div class="portal-period-bar">
            <div class="portal-period-field">
              <label for="p-mes">Mes</label>
              <select id="p-mes" v-model="mesFiltro">
                <option value="todos">Todos los meses</option>
                <option v-for="(nombre, idx) in NOMBRES_MESES" :key="nombre" :value="idx + 1">
                  {{ nombre }}
                </option>
              </select>
            </div>
            <div class="portal-period-field">
              <label for="p-anio">Año</label>
              <select id="p-anio" v-model="anioFiltro">
                <option value="todos">Todos los años</option>
                <option v-for="anio in aniosDisponibles" :key="anio" :value="anio">
                  {{ anio }}
                </option>
              </select>
            </div>
            <button
              v-if="mesFiltro !== 'todos' || anioFiltro !== 'todos'"
              type="button"
              class="btn-portal-reset"
              @click="limpiarFiltroPeriodo"
            >
              Ver todos
            </button>
          </div>

          <div v-if="pagosFiltrados.length === 0" class="empty-state">
            No tienes pagos registrados en {{ etiquetaPeriodo }}.
          </div>

          <div v-else class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Pagos realizados</th>
                  <th>Concepto</th>
                  <th>Monto</th>
                  <th>Recibo</th>
                  <th>Acción</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="pago in pagosFiltrados" :key="pago.id_pago">
                  <td>
                    <div class="bold-cell">{{ pago.fecha_pago }}</div>
                    <div class="sub-cell">{{ pago.hora_pago }} hrs · {{ pago.metodo_pago }}</div>
                  </td>
                  <td>{{ pago.concepto_pago }}</td>
                  <td class="bold-cell">${{ formatearDinero(pago.monto_pagado) }}</td>
                  <td><span class="folio-pill">{{ pago.folio_recibo }}</span></td>
                  <td><button class="btn-print" @click="abrirRecibo(pago)">Imprimir</button></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ==================== VISTA 3: MIS RECIBOS ==================== -->
        <div v-else class="table-view">
          <div class="section-head">
            <div>
              <h2>Mis recibos</h2>
              <p>Comprobantes de {{ etiquetaPeriodo }} con folio oficial.</p>
            </div>
            <span class="count-chip">{{ pagosFiltrados.length }} recibo(s)</span>
          </div>

          <div class="portal-period-bar">
            <div class="portal-period-field">
              <label for="r-mes">Mes</label>
              <select id="r-mes" v-model="mesFiltro">
                <option value="todos">Todos los meses</option>
                <option v-for="(nombre, idx) in NOMBRES_MESES" :key="nombre" :value="idx + 1">
                  {{ nombre }}
                </option>
              </select>
            </div>
            <div class="portal-period-field">
              <label for="r-anio">Año</label>
              <select id="r-anio" v-model="anioFiltro">
                <option value="todos">Todos los años</option>
                <option v-for="anio in aniosDisponibles" :key="anio" :value="anio">
                  {{ anio }}
                </option>
              </select>
            </div>
            <button
              v-if="mesFiltro !== 'todos' || anioFiltro !== 'todos'"
              type="button"
              class="btn-portal-reset"
              @click="limpiarFiltroPeriodo"
            >
              Ver todos
            </button>
          </div>

          <div v-if="pagosFiltrados.length === 0" class="empty-state">
            No hay recibos disponibles en {{ etiquetaPeriodo }}.
          </div>

          <div v-else class="receipt-list">
            <div v-for="rec in pagosFiltrados" :key="rec.id_pago" class="receipt-row-card">
              <div class="receipt-row-left">
                <div class="receipt-icon-box">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2z" />
                    <path d="M9 7h6M9 11h6M9 15h4" />
                  </svg>
                </div>
                <div>
                  <div class="receipt-row-title">
                    <span class="folio-pill">{{ rec.folio_recibo }}</span>
                    <strong>${{ formatearDinero(rec.monto_pagado) }} MXN</strong>
                  </div>
                  <div class="receipt-row-sub">
                    Fecha: {{ rec.fecha_pago }} · {{ rec.concepto_pago }}
                  </div>
                </div>
              </div>

              <button class="btn-print" @click="abrirRecibo(rec)">Imprimir</button>
            </div>
          </div>
        </div>
      </section>
    </main>

    <!-- Modal de Vista Previa e Impresión de Recibo -->
    <div v-if="reciboSeleccionado" class="modal-overlay" @click.self="cerrarRecibo">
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
              <label>Método de pago</label>
              <span>{{ reciboSeleccionado.metodo_pago }}</span>
            </div>
            <div>
              <label>Atendido por</label>
              <span>{{ reciboSeleccionado.cajero_nombre }}</span>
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

          <div class="modal-actions">
            <button class="btn-cancel" @click="cerrarRecibo">Cerrar</button>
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
.portal-backdrop {
  min-height: 100vh;
  padding: 18px 24px 28px;
  display: flex;
  flex-direction: column;
  gap: 20px;
  background:
    radial-gradient(circle at 18% 22%, rgba(255, 255, 255, 0.72) 0%, transparent 38%),
    radial-gradient(circle at 82% 18%, rgba(165, 243, 252, 0.65) 0%, transparent 42%),
    radial-gradient(circle at 74% 85%, rgba(103, 232, 249, 0.55) 0%, transparent 45%),
    linear-gradient(135deg, #c2f0fb 0%, #99e2f5 48%, #b8effb 100%);
}

.portal-topbar {
  background: linear-gradient(90deg, #0b2447 0%, #0f3a60 55%, #125b78 100%);
  color: #ffffff;
  border-radius: 20px;
  padding: 14px 24px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 16px;
  box-shadow: 0 14px 30px rgba(8, 27, 51, 0.22);
}

.brand-cluster { display: flex; align-items: center; gap: 12px; }
.logo-drop-wrap { width: 38px; height: 38px; filter: drop-shadow(0 0 10px rgba(6, 182, 212, 0.7)); }
.drop-svg { width: 100%; height: 100%; }
.brand-name { font-size: 1.05rem; font-weight: 800; letter-spacing: 0.04em; }
.brand-sub { font-size: 0.74rem; color: #bae6fd; }

.top-nav { display: flex; align-items: center; gap: 8px; background: rgba(255, 255, 255, 0.08); padding: 5px; border-radius: 999px; }
.top-link { background: transparent; border: none; color: #cbd5e1; padding: 8px 20px; border-radius: 999px; font-size: 0.9rem; font-weight: 600; cursor: pointer; transition: all 0.2s ease; }
.top-link:hover { color: #ffffff; }
.top-link.active { background: linear-gradient(90deg, #06b6d4 0%, #22d3ee 100%); color: #ffffff; box-shadow: 0 4px 12px rgba(6, 182, 212, 0.42); }

.user-cluster { display: flex; align-items: center; gap: 12px; }
.user-chip { display: flex; align-items: center; gap: 8px; background: rgba(255, 255, 255, 0.1); padding: 5px 12px 5px 6px; border-radius: 999px; }
.user-avatar { width: 30px; height: 30px; border-radius: 50%; background: linear-gradient(135deg, #38bdf8, #0284c7); color: #ffffff; font-size: 0.76rem; font-weight: 700; display: flex; align-items: center; justify-content: center; }
.user-account { font-size: 0.82rem; font-weight: 600; color: #e0f2fe; }
.btn-logout { padding: 8px 14px; border-radius: 10px; background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(186, 230, 253, 0.35); color: #ffffff; font-size: 0.84rem; font-weight: 600; cursor: pointer; transition: all 0.2s; }
.btn-logout:hover { background: #ef4444; border-color: #ef4444; }
.alert-error { background: rgba(254, 226, 226, 0.94); color: #991b1b; border: 1px solid #fca5a5; padding: 12px 16px; border-radius: 14px; font-size: 0.9rem; }

.portal-shell { flex: 1; display: grid; grid-template-columns: 380px 1fr; gap: 22px; align-items: stretch; }

.portal-info-panel {
  position: relative;
  border-radius: 24px;
  padding: 32px 26px 26px;
  background: linear-gradient(155deg, #0b2447 0%, #0f3a60 52%, #156e8f 100%);
  color: #ffffff;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 24px;
  overflow: hidden;
  box-shadow: 0 18px 36px rgba(8, 27, 51, 0.22);
}

.panel-waves { position: absolute; left: 0; bottom: 0; width: 100%; height: 220px; pointer-events: none; }
.info-top { position: relative; z-index: 2; }
.info-top h1 { font-size: 1.85rem; font-weight: 800; line-height: 1.2; margin-bottom: 12px; }
.info-desc { font-size: 0.94rem; color: #dbeafe; line-height: 1.58; }

.account-summary-card {
  position: relative; z-index: 2;
  background: rgba(255, 255, 255, 0.12); backdrop-filter: blur(10px);
  border: 1px solid rgba(255, 255, 255, 0.22); border-radius: 18px; padding: 18px;
}

.summary-header { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 14px; font-size: 0.74rem; font-weight: 700; letter-spacing: 0.08em; color: #bae6fd; }
.summary-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.summary-grid .span-2 { grid-column: 1 / -1; }
.summary-grid label { display: block; font-size: 0.72rem; color: #bae6fd; margin-bottom: 2px; }
.summary-grid strong, .summary-grid span { font-size: 0.88rem; color: #ffffff; }
.saldo-big { font-size: 1.25rem !important; font-weight: 800; }

.status-pill { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: 0.74rem; font-weight: 700; letter-spacing: 0; }
.pill-dot { width: 7px; height: 7px; border-radius: 50%; }
.status-ok { background: #dcfce7; color: #15803d; }
.status-ok .pill-dot { background: #22c55e; }
.status-debt { background: #fee2e2; color: #b91c1c; }
.status-debt .pill-dot { background: #ef4444; }
.status-pending { background: #fef3c7; color: #b45309; }
.status-pending .pill-dot { background: #f59e0b; }

.portal-main-panel {
  background: rgba(255, 255, 255, 0.92); backdrop-filter: blur(12px);
  border-radius: 24px; padding: 30px 32px;
  border: 1px solid rgba(255, 255, 255, 0.96); box-shadow: 0 18px 36px rgba(15, 23, 42, 0.08);
  display: flex; flex-direction: column;
}

.empty-state { text-align: center; padding: 3rem 1rem; color: #64748b; font-size: 0.95rem; }

.welcome-view { flex: 1; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; padding: 8px 0; }
.welcome-eyebrow { display: inline-block; padding: 6px 14px; border-radius: 999px; background: #e0f2fe; color: #0369a1; font-size: 0.8rem; font-weight: 700; margin-bottom: 12px; }
.welcome-big { font-size: 2.4rem; font-weight: 900; color: #0b2447; letter-spacing: -0.02em; margin-bottom: 4px; }
.welcome-user { font-size: 1.28rem; font-weight: 600; color: #125b78; margin-bottom: 22px; }

.mini-kpi-grid { width: 100%; max-width: 720px; display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px; margin-bottom: 20px; }
.mini-kpi { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; padding: 16px; display: flex; flex-direction: column; gap: 4px; border-bottom: 4px solid #06b6d4; }
.kpi-red { border-bottom-color: #ef4444; }
.kpi-green { border-bottom-color: #10b981; }
.kpi-blue { border-bottom-color: #0ea5e9; }
.mini-label { font-size: 0.8rem; font-weight: 600; color: #64748b; }
.mini-val { font-size: 1.6rem; font-weight: 800; color: #0f172a; }
.mini-sub { font-size: 0.78rem; color: #475569; }

/* Medidor del habitante */
.citizen-meter-card {
  width: 100%;
  max-width: 720px;
  text-align: left;
  background: #f0f9ff;
  border: 1.5px solid #bae6fd;
  border-radius: 18px;
  padding: 18px 20px;
  margin-bottom: 24px;
}

.citizen-meter-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 12px;
}

.citizen-meter-top strong { display: block; font-size: 0.96rem; color: #0b2447; }
.citizen-meter-top span { font-size: 0.76rem; color: #64748b; }

.citizen-meter-nums {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  margin-bottom: 8px;
  font-size: 0.85rem;
  color: #475569;
}

.citizen-meter-nums strong { font-size: 1.2rem; color: #0369a1; }

.progress-track { width: 100%; height: 12px; background: #dbeafe; border-radius: 999px; overflow: hidden; margin-bottom: 10px; }
.progress-fill { height: 100%; border-radius: 999px; transition: width 0.5s ease; }
.bar-cyan { background: linear-gradient(90deg, #06b6d4, #22d3ee); }
.bar-amber { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
.bar-red { background: linear-gradient(90deg, #ef4444, #f87171); }

.citizen-meter-note { font-size: 0.82rem; color: #334155; }
.citizen-meter-note.excess { color: #b91c1c; }

.cta-row { display: flex; gap: 12px; flex-wrap: wrap; justify-content: center; }
.btn-cta { padding: 13px 28px; border: none; border-radius: 12px; background: linear-gradient(90deg, #06b6d4 0%, #0284c7 100%); color: #ffffff; font-size: 0.98rem; font-weight: 700; cursor: pointer; box-shadow: 0 8px 20px rgba(6, 182, 212, 0.36); }
.btn-secondary { padding: 13px 24px; border: 1.5px solid #cbd5e1; border-radius: 12px; background: #ffffff; color: #0f172a; font-size: 0.94rem; font-weight: 600; cursor: pointer; }
.btn-secondary:hover { background: #f0f9ff; border-color: #06b6d4; }

.section-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 22px; }
.section-head h2 { font-size: 1.6rem; color: #0b2447; font-weight: 800; }
.section-head p { font-size: 0.88rem; color: #64748b; margin-top: 2px; }
.count-chip { background: #e0f2fe; color: #0369a1; font-size: 0.82rem; font-weight: 700; padding: 6px 14px; border-radius: 999px; }

.portal-period-bar {
  display: flex;
  align-items: flex-end;
  flex-wrap: wrap;
  gap: 12px;
  padding: 12px 14px;
  margin-bottom: 18px;
  border-radius: 14px;
  background: #f0f9ff;
  border: 1px solid #bae6fd;
}
.portal-period-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.portal-period-field label {
  font-size: 0.72rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #0369a1;
}
.portal-period-field select {
  min-width: 155px;
  padding: 8px 11px;
  border-radius: 10px;
  border: 1.5px solid #cbd5e1;
  background: #ffffff;
  color: #0f172a;
  font-size: 0.86rem;
  font-weight: 600;
  outline: none;
  cursor: pointer;
}
.btn-portal-reset {
  padding: 8px 14px;
  border-radius: 10px;
  border: none;
  background: #0d213d;
  color: #ffffff;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
}
.btn-portal-reset:hover { background: #125b78; }

.table-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
th { text-align: left; padding: 12px 10px; color: #1e293b; font-weight: 700; border-bottom: 1.5px solid #e2e8f0; }
td { padding: 15px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.bold-cell { font-weight: 700; color: #0f172a; }
.sub-cell { font-size: 0.78rem; color: #64748b; margin-top: 2px; }
.folio-pill { display: inline-block; padding: 5px 10px; border-radius: 8px; background: #e0f2fe; color: #0369a1; font-family: monospace; font-weight: 700; font-size: 0.84rem; }
.btn-print { background: linear-gradient(90deg, #0d213d 0%, #125b78 100%); color: #ffffff; border: none; padding: 8px 16px; border-radius: 10px; font-size: 0.83rem; font-weight: 600; cursor: pointer; }
.btn-print:hover { background: linear-gradient(90deg, #06b6d4 0%, #0284c7 100%); }

.receipt-list { display: flex; flex-direction: column; gap: 12px; }
.receipt-row-card { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; padding: 16px 18px; border-radius: 16px; background: #f8fafc; border: 1px solid #e2e8f0; }
.receipt-row-left { display: flex; align-items: center; gap: 14px; }
.receipt-icon-box { width: 42px; height: 42px; border-radius: 12px; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.receipt-icon-box svg { width: 22px; height: 22px; }
.receipt-row-title { display: flex; align-items: center; gap: 10px; margin-bottom: 4px; }
.receipt-row-sub { font-size: 0.82rem; color: #64748b; }

.modal-overlay { position: fixed; inset: 0; background: rgba(8, 27, 51, 0.55); backdrop-filter: blur(4px); display: flex; align-items: center; justify-content: center; z-index: 50; padding: 16px; }
.receipt-modal { background: #ffffff; width: 100%; max-width: 540px; border-radius: 22px; overflow: hidden; box-shadow: 0 24px 55px rgba(8, 27, 51, 0.35); }
.receipt-banner { background: linear-gradient(120deg, #0b2447 0%, #104e75 55%, #1985a1 100%); color: #ffffff; padding: 22px 24px; display: flex; justify-content: space-between; align-items: center; gap: 14px; }
.receipt-brand { font-size: 1.12rem; font-weight: 800; }
.receipt-community { font-size: 0.8rem; color: #bae6fd; margin-top: 3px; }
.receipt-folio-card { background: rgba(255, 255, 255, 0.14); border: 1px solid rgba(255, 255, 255, 0.25); border-radius: 12px; padding: 8px 14px; text-align: right; }
.receipt-folio-card span { display: block; font-size: 0.68rem; letter-spacing: 0.08em; color: #bae6fd; }
.receipt-folio-card strong { font-family: monospace; font-size: 1rem; color: #ffffff; }
.receipt-body { padding: 22px 24px; }
.receipt-meta { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 0.85rem; color: #334155; margin-bottom: 16px; }
.receipt-confirmed { background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 999px; font-size: 0.78rem; font-weight: 700; }
.receipt-info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 14px 16px; margin-bottom: 16px; font-size: 0.88rem; }
.receipt-info-grid label { display: block; font-size: 0.74rem; color: #64748b; margin-bottom: 2px; }
.receipt-span { grid-column: 1 / -1; }
.receipt-total-bar { display: flex; justify-content: space-between; align-items: center; background: #0b2447; color: #ffffff; padding: 14px 18px; border-radius: 14px; margin-bottom: 18px; }
.receipt-total-bar span { font-size: 0.88rem; color: #bae6fd; font-weight: 600; }
.receipt-total-bar strong { font-size: 1.35rem; font-weight: 800; }
.modal-actions { display: flex; justify-content: flex-end; gap: 10px; }
.btn-cancel { padding: 9px 16px; background: #f1f5f9; border: 1px solid #cbd5e1; color: #334155; border-radius: 10px; font-weight: 600; cursor: pointer; }
.btn-confirm { padding: 9px 18px; background: linear-gradient(90deg, #06b6d4 0%, #0284c7 100%); color: #ffffff; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; }

@media (max-width: 960px) {
  .portal-shell { grid-template-columns: 1fr; }
}
</style>
