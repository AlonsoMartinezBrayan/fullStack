<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'


const route = useRoute()
const router = useRouter()


// Modo según la ruta: '/login/admin' o '/login/usuario'
const modo = computed(() => {
  const param = String(route.params.modo || '').toLowerCase()
  return param === 'admin' ? 'admin' : 'usuario'
})
const esAdmin = computed(() => modo.value === 'admin')


// Pestaña activa (solo el acceso de admin permite 'register')
const activeTab = ref('login')


// Estado de inicio de sesión
const correo = ref('')
const password = ref('')
const mostrarPassword = ref(false)
const error = ref('')
const successMsg = ref('')
const infoMsg = ref('')
const loading = ref(false)


// Estado de "Crear cuenta de administrador" (protegido con código de autorización)
const regNombre = ref('')
const regComunidad = ref('Ejido El Lobo y Anexas')
const regCorreo = ref('')
const regPassword = ref('')
const regCodigo = ref('')
const mostrarRegPassword = ref(false)
const registrando = ref(false)


function validarRuta() {
  const param = String(route.params.modo || '').toLowerCase()
  if (param !== 'admin' && param !== 'usuario') {
    router.replace('/')
  }
}


watch(
  () => route.params.modo,
  () => {
    validarRuta()
    activeTab.value = 'login'
    error.value = ''
    successMsg.value = ''
    infoMsg.value = ''
  }
)


onMounted(validarRuta)


function cambiarTab(tab) {
  if (!esAdmin.value && tab === 'register') return
  activeTab.value = tab
  error.value = ''
  successMsg.value = ''
  infoMsg.value = ''
}


function volverAlInicio() {
  router.push('/')
}


async function iniciarSesion() {
  error.value = ''
  successMsg.value = ''
  infoMsg.value = ''


  if (!correo.value.trim() || !password.value) {
    error.value = 'Por favor, llena todos los campos.'
    return
  }


  loading.value = true
  try {
    const res = await fetch('/api/login.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        correo: correo.value.trim(),
        password: password.value,
        tipo_acceso: modo.value
      })
    })


    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'Usuario o contraseña incorrectos')
    }


    const idRol = Number(data.user?.id_rol ?? 2)
    if (idRol === 1) {
      router.push('/dashboard')
    } else {
      router.push('/portal')
    }
  } catch (e) {
    error.value = e.message || 'Correo o contraseña incorrectos'
  } finally {
    loading.value = false
  }
}


async function registrarAdministrador() {
  error.value = ''
  successMsg.value = ''
  infoMsg.value = ''


  if (
    !regNombre.value.trim() ||
    !regCorreo.value.trim() ||
    !regPassword.value ||
    !regCodigo.value.trim()
  ) {
    error.value = 'Por favor, completa todos los campos, incluido el código de autorización.'
    return
  }


  registrando.value = true
  try {
    const res = await fetch('/api/registrar_admin.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        nombre_completo: regNombre.value.trim(),
        comunidad: regComunidad.value.trim(),
        correo_usuario: regCorreo.value.trim(),
        password: regPassword.value,
        codigo_autorizacion: regCodigo.value.trim()
      })
    })
    const data = await res.json()
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'No se pudo crear la cuenta')
    }


    const correoCreado = regCorreo.value.trim()
    regNombre.value = ''
    regCorreo.value = ''
    regPassword.value = ''
    regCodigo.value = ''


    activeTab.value = 'login'
    correo.value = correoCreado
    password.value = ''
    successMsg.value = data.message || 'Cuenta de administrador creada. Ya puedes iniciar sesión.'
  } catch (e) {
    error.value = e.message || 'Error al registrar la cuenta'
  } finally {
    registrando.value = false
  }
}


function mostrarAyudaPassword() {
  error.value = ''
  successMsg.value = ''
  infoMsg.value = esAdmin.value
    ? 'Si olvidaste tu contraseña de administrador, solicita el restablecimiento a la Dirección General del Comité.'
    : 'Si olvidaste tu contraseña o aún no tienes cuenta, acude a la oficina del Comité de Agua del Ejido El Lobo.'
}
</script>


<template>
  <div class="login-layout">
    <!-- Lado izquierdo: pantalla completa 50% con insignia UNIKA y viñetas -->
    <section class="login-info">
      <svg class="info-waves" viewBox="0 0 700 260" preserveAspectRatio="none">
        <path
          d="M0,150 C160,80 310,210 490,120 C590,70 650,105 700,85 L700,260 L0,260 Z"
          fill="rgba(56, 189, 248, 0.14)"
        />
        <path
          d="M0,190 C200,130 370,235 540,160 C620,125 668,145 700,132 L700,260 L0,260 Z"
          fill="rgba(103, 232, 249, 0.16)"
        />
      </svg>


      <div class="info-content">
        <div class="brand-badge">
          <div class="logo-drop-wrap">
            <svg viewBox="0 0 64 64" class="drop-svg">
              <defs>
                <radialGradient id="loginDropV5" cx="35%" cy="30%" r="70%">
                  <stop offset="0%" stop-color="#a5f3fc" />
                  <stop offset="45%" stop-color="#06b6d4" />
                  <stop offset="100%" stop-color="#0369a1" />
                </radialGradient>
              </defs>
              <path
                d="M32 6 C32 6 12 28 12 42 C12 53 21 60 32 60 C43 60 52 53 52 42 C52 28 32 6 32 6 Z"
                fill="url(#loginDropV5)"
              />
              <ellipse
                cx="25"
                cy="36"
                rx="5"
                ry="9"
                fill="rgba(255,255,255,0.45)"
                transform="rotate(-18 25 36)"
              />
            </svg>
          </div>
          <div class="brand-label">
            <strong>UNIKA</strong>
            <span>Gestión de Agua Potable</span>
          </div>
        </div>


        <h1>Control claro del agua<br />para cada comunidad.</h1>


        <p class="hero-desc">
          Sistema de gestión y control de pagos del servicio de agua para los ejidos de la
          delegación Álvaro Obregón.
        </p>


        <div class="hero-highlights">
          <div class="highlight-item">
            <span class="highlight-dot"></span>
            <span>Seguimiento de adeudos y abonos en tiempo real</span>
          </div>
          <div class="highlight-item">
            <span class="highlight-dot"></span>
            <span>Recibos digitales con folio automático</span>
          </div>
          <div class="highlight-item">
            <span class="highlight-dot"></span>
            <span>Padrón centralizado · Ejido El Lobo y Anexas</span>
          </div>
        </div>


        <p class="beta-text">
          {{
            esAdmin
              ? 'Acceso exclusivo del Comité de Agua · Panel Administrativo.'
              : 'Portal ciudadano · Consulta tus pagos y recibos digitales.'
          }}
        </p>
      </div>
    </section>


    <!-- Lado derecho: formulario adaptado al perfil elegido -->
    <section class="login-form-container">
      <div class="login-card">
        <!-- Barra superior para regresar al selector -->
        <div class="top-bar-back">
          <button type="button" class="back-btn" @click="volverAlInicio">
            ← Cambiar tipo de acceso
          </button>
          <span class="mode-chip" :class="esAdmin ? 'chip-admin' : 'chip-user'">
            {{ esAdmin ? 'Administrador' : 'Usuario' }}
          </span>
        </div>


        <!-- Pestañas solo en modo Administrador -->
        <div v-if="esAdmin" class="pill-tabs">
          <button
            type="button"
            class="pill-tab"
            :class="{ active: activeTab === 'login' }"
            @click="cambiarTab('login')"
          >
            Iniciar sesión
          </button>
          <button
            type="button"
            class="pill-tab"
            :class="{ active: activeTab === 'register' }"
            @click="cambiarTab('register')"
          >
            Crear cuenta
          </button>
        </div>


        <!-- Encabezado Bienvenido -->
        <div class="welcome-banner">
          <div class="welcome-title">
            <template v-if="esAdmin">
              {{ activeTab === 'login' ? 'Acceso Administrativo' : 'Registrar Administrador' }}
            </template>
            <template v-else>
              Portal del Habitante
            </template>
          </div>
          <p class="welcome-sub">
            <template v-if="esAdmin">
              {{
                activeTab === 'login'
                  ? 'Ingresa con tu cuenta del Comité para gestionar cobros y clientes.'
                  : 'Se requiere el código de autorización del Comité para dar de alta un administrador.'
              }}
            </template>
            <template v-else>
              Ingresa el correo y contraseña proporcionados por el Comité de Agua.
            </template>
          </p>
        </div>


        <!-- Mensajes de estado -->
        <div v-if="successMsg" class="alert-success">{{ successMsg }}</div>
        <div v-if="error" class="alert-error">{{ error }}</div>
        <div v-if="infoMsg" class="alert-info">{{ infoMsg }}</div>


        <!-- Formulario de Login (Admin o Habitante) -->
        <form v-if="activeTab === 'login'" @submit.prevent="iniciarSesion" class="auth-form">
          <div class="field">
            <label for="correo">Usuario o correo</label>
            <div class="input-wrap">
              <svg class="field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                <circle cx="12" cy="7" r="4" />
              </svg>
              <input
                id="correo"
                v-model="correo"
                type="text"
                :placeholder="esAdmin ? 'Ej. admin' : 'Ej. juan.martinez@ejido.local'"
                autocomplete="username"
                required
              />
            </div>
          </div>


          <div class="field">
            <label for="password">Contraseña</label>
            <div class="input-wrap">
              <svg class="field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <rect x="4" y="11" width="16" height="10" rx="2" />
                <path d="M8 11V7a4 4 0 0 1 8 0v4" />
              </svg>
              <input
                id="password"
                v-model="password"
                :type="mostrarPassword ? 'text' : 'password'"
                placeholder="Ingresa tu contraseña"
                autocomplete="current-password"
                required
              />
              <button
                type="button"
                class="toggle-pass"
                @click="mostrarPassword = !mostrarPassword"
              >
                {{ mostrarPassword ? 'Ocultar' : 'Ver' }}
              </button>
            </div>
          </div>


          <button type="submit" class="btn-primary" :disabled="loading">
            {{
              loading
                ? 'Validando acceso...'
                : esAdmin
                  ? 'Entrar al Panel Administrativo'
                  : 'Entrar a Mi Portal'
            }}
          </button>


          <div class="form-footer">
            <button type="button" class="forgot-btn" @click="mostrarAyudaPassword">
              ¿Olvidaste tu contraseña?
            </button>
          </div>


          <!-- Aviso claro para habitantes (sin registro libre) -->
          <div v-if="!esAdmin" class="resident-help">
            ¿Aún no tienes acceso? Tu alta y número de toma los registra directamente el Comité de
            Agua de tu comunidad.
          </div>
        </form>


        <!-- Formulario protegido de Crear cuenta de Administrador -->
        <form v-else @submit.prevent="registrarAdministrador" class="auth-form">
          <div class="field">
            <label for="reg-nombre">Nombre y apellidos</label>
            <div class="input-wrap">
              <input
                id="reg-nombre"
                v-model="regNombre"
                type="text"
                class="no-icon"
                placeholder="Ej. Brayan Alonso Martínez"
                required
              />
            </div>
          </div>


          <div class="field">
            <label for="reg-comunidad">Comunidad a cargo</label>
            <div class="input-wrap">
              <input
                id="reg-comunidad"
                v-model="regComunidad"
                type="text"
                class="no-icon"
                placeholder="Ej. Ejido El Lobo y Anexas"
                required
              />
            </div>
          </div>


          <div class="field">
            <label for="reg-correo">Correo o usuario</label>
            <div class="input-wrap">
              <input
                id="reg-correo"
                v-model="regCorreo"
                type="text"
                class="no-icon"
                placeholder="Ej. tesorero@unika.local"
                required
              />
            </div>
          </div>


          <div class="field">
            <label for="reg-pass">Contraseña</label>
            <div class="input-wrap">
              <input
                id="reg-pass"
                v-model="regPassword"
                :type="mostrarRegPassword ? 'text' : 'password'"
                class="no-icon has-toggle"
                placeholder="Mínimo 4 caracteres"
                minlength="4"
                required
              />
              <button
                type="button"
                class="toggle-pass"
                @click="mostrarRegPassword = !mostrarRegPassword"
              >
                {{ mostrarRegPassword ? 'Ocultar' : 'Ver' }}
              </button>
            </div>
          </div>


          <div class="field">
            <label for="reg-codigo">Código de autorización del Comité *</label>
            <div class="input-wrap">
              <svg class="field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="M12 2L4 5v6c0 5.5 3.4 10.6 8 12 4.6-1.4 8-6.5 8-12V5l-8-3z" />
              </svg>
              <input
                id="reg-codigo"
                v-model="regCodigo"
                type="password"
                placeholder="Clave secreta del comité"
                required
              />
            </div>
          </div>


          <button type="submit" class="btn-primary" :disabled="registrando">
            {{ registrando ? 'Verificando y creando cuenta...' : 'Registrar administrador' }}
          </button>
        </form>
      </div>
    </section>
  </div>
</template>


<style scoped>
/* Pantalla completa dividida 50 / 50 */
.login-layout {
  display: flex;
  min-height: 100vh;
  width: 100%;
}


/* Mitad izquierda con paleta azul marino y ondas del Dashboard */
.login-info {
  flex: 1;
  position: relative;
  padding: 4rem 4.5rem;
  display: flex;
  flex-direction: column;
  justify-content: center;
  overflow: hidden;
  background:
    radial-gradient(circle at 18% 20%, rgba(34, 211, 238, 0.22) 0%, transparent 45%),
    linear-gradient(145deg, #0b2447 0%, #0f3a60 52%, #156e8f 100%);
  color: #ffffff;
}


.info-waves {
  position: absolute;
  left: 0;
  bottom: 0;
  width: 100%;
  height: 260px;
  pointer-events: none;
}


.info-content {
  position: relative;
  z-index: 2;
  max-width: 520px;
}


.brand-badge {
  display: inline-flex;
  align-items: center;
  gap: 12px;
  padding: 8px 18px 8px 10px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.18);
  margin-bottom: 2rem;
}


.logo-drop-wrap {
  width: 38px;
  height: 38px;
  display: flex;
  align-items: center;
  justify-content: center;
  filter: drop-shadow(0 0 10px rgba(6, 182, 212, 0.7));
}


.drop-svg {
  width: 100%;
  height: 100%;
}


.brand-label {
  display: flex;
  flex-direction: column;
  line-height: 1.15;
}


.brand-label strong {
  font-size: 0.95rem;
  letter-spacing: 0.06em;
  color: #ffffff;
}


.brand-label span {
  font-size: 0.76rem;
  color: #bae6fd;
}


.login-info h1 {
  font-size: 2.65rem;
  font-weight: 800;
  color: #ffffff;
  line-height: 1.18;
  letter-spacing: -0.02em;
  margin-bottom: 1.3rem;
}


.hero-desc {
  font-size: 1.12rem;
  color: #dbeafe;
  line-height: 1.62;
  max-width: 490px;
  margin-bottom: 1.8rem;
}


.hero-highlights {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-bottom: 2rem;
}


.highlight-item {
  display: flex;
  align-items: center;
  gap: 11px;
  font-size: 0.96rem;
  color: #e0f2fe;
}


.highlight-dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: #22d3ee;
  box-shadow: 0 0 8px rgba(34, 211, 238, 0.85);
  flex-shrink: 0;
}


.beta-text {
  color: #93c5fd;
  font-size: 0.95rem;
  line-height: 1.5;
  max-width: 480px;
}


/* Mitad derecha */
.login-form-container {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2.5rem;
  background:
    radial-gradient(circle at 88% 12%, rgba(165, 243, 252, 0.35) 0%, transparent 40%),
    radial-gradient(circle at 15% 90%, rgba(186, 230, 253, 0.35) 0%, transparent 42%),
    #ffffff;
}


.login-card {
  width: 100%;
  max-width: 420px;
  padding: 1.25rem;
}


.top-bar-back {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 1.25rem;
}


.back-btn {
  background: none;
  border: none;
  color: #0369a1;
  font-size: 0.86rem;
  font-weight: 600;
  cursor: pointer;
  padding: 4px 0;
}


.back-btn:hover {
  text-decoration: underline;
}


.mode-chip {
  font-size: 0.74rem;
  font-weight: 700;
  padding: 4px 11px;
  border-radius: 999px;
}


.chip-admin {
  background: #dbeafe;
  color: #1e3a8a;
}


.chip-user {
  background: #e0f2fe;
  color: #0369a1;
}


.pill-tabs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6px;
  background: #e2e8f0;
  padding: 5px;
  border-radius: 999px;
  margin-bottom: 1.35rem;
}


.pill-tab {
  padding: 10px 14px;
  border: none;
  border-radius: 999px;
  background: transparent;
  color: #475569;
  font-size: 0.88rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
}


.pill-tab.active {
  background: linear-gradient(90deg, #125b78, #1a7a9b);
  color: #ffffff;
  box-shadow: 0 4px 12px rgba(18, 91, 120, 0.28);
}


.welcome-banner {
  background: linear-gradient(120deg, #0d213d 0%, #104e75 65%, #157496 100%);
  color: #ffffff;
  border-radius: 18px;
  padding: 18px 20px;
  margin-bottom: 1.45rem;
  text-align: center;
  box-shadow: 0 10px 22px rgba(11, 36, 71, 0.16);
}


.welcome-title {
  font-size: 1.32rem;
  font-weight: 700;
  margin-bottom: 4px;
}


.welcome-sub {
  font-size: 0.82rem;
  color: #bae6fd;
  line-height: 1.4;
}


/* Alertas */
.alert-success {
  background: #dcfce7;
  color: #166534;
  border: 1px solid #86efac;
  padding: 10px 14px;
  border-radius: 12px;
  font-size: 0.85rem;
  font-weight: 600;
  margin-bottom: 1rem;
}


.alert-error {
  background: #fee2e2;
  color: #b91c1c;
  border: 1px solid #fca5a5;
  padding: 10px 14px;
  border-radius: 12px;
  font-size: 0.85rem;
  font-weight: 500;
  margin-bottom: 1rem;
}


.alert-info {
  background: #e0f2fe;
  color: #0369a1;
  border: 1px solid #7dd3fc;
  padding: 10px 14px;
  border-radius: 12px;
  font-size: 0.84rem;
  line-height: 1.4;
  margin-bottom: 1rem;
}


/* Campos */
.auth-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}


.field label {
  display: block;
  font-size: 0.84rem;
  font-weight: 600;
  color: #1e293b;
  margin-bottom: 6px;
}


.input-wrap {
  position: relative;
  display: flex;
  align-items: center;
}


.field-icon {
  position: absolute;
  left: 14px;
  width: 18px;
  height: 18px;
  color: #64748b;
  pointer-events: none;
}


.input-wrap input {
  width: 100%;
  padding: 12px 62px 12px 42px;
  border-radius: 12px;
  border: 1.5px solid #cbd5e1;
  background: #f8fafc;
  font-size: 0.92rem;
  color: #0f172a;
  outline: none;
  transition: all 0.2s ease;
}


.input-wrap input.no-icon {
  padding-left: 14px;
  padding-right: 14px;
}


.input-wrap input.has-toggle {
  padding-right: 62px;
}


.input-wrap input:focus {
  background: #ffffff;
  border-color: #06b6d4;
  box-shadow: 0 0 0 4px rgba(6, 182, 212, 0.16);
}


.toggle-pass {
  position: absolute;
  right: 12px;
  background: none;
  border: none;
  color: #0284c7;
  font-size: 0.78rem;
  font-weight: 600;
  cursor: pointer;
}


.btn-primary {
  width: 100%;
  margin-top: 6px;
  padding: 13px;
  border: none;
  border-radius: 12px;
  background: linear-gradient(90deg, #06b6d4 0%, #0284c7 100%);
  color: #ffffff;
  font-size: 0.96rem;
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 8px 20px rgba(6, 182, 212, 0.36);
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}


.btn-primary:hover:not(:disabled) {
  transform: translateY(-1px);
  box-shadow: 0 10px 24px rgba(2, 132, 199, 0.45);
}


.btn-primary:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}


.form-footer {
  text-align: center;
  margin-top: 2px;
}


.forgot-btn {
  background: none;
  border: none;
  color: #475569;
  font-size: 0.84rem;
  text-decoration: underline;
  cursor: pointer;
}


.forgot-btn:hover {
  color: #0284c7;
}


.resident-help {
  margin-top: 4px;
  padding: 12px 14px;
  border-radius: 12px;
  background: #f0f9ff;
  border: 1px solid #bae6fd;
  font-size: 0.81rem;
  color: #334155;
  line-height: 1.45;
  text-align: center;
}


@media (max-width: 820px) {
  .login-layout {
    flex-direction: column;
  }


  .login-info {
    padding: 3rem 2rem;
  }


  .login-info h1 {
    font-size: 2rem;
  }
}
</style>