<script setup>
import { useRouter } from 'vue-router'

const router = useRouter()

function irA(modo) {
  router.push(`/login/${modo}`)
}
</script>

<template>
  <div class="entry-layout">
    <!-- Mitad izquierda: misma identidad acuática UNIKA -->
    <section class="entry-info">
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
                <radialGradient id="inicioDropGrad" cx="35%" cy="30%" r="70%">
                  <stop offset="0%" stop-color="#a5f3fc" />
                  <stop offset="45%" stop-color="#06b6d4" />
                  <stop offset="100%" stop-color="#0369a1" />
                </radialGradient>
              </defs>
              <path
                d="M32 6 C32 6 12 28 12 42 C12 53 21 60 32 60 C43 60 52 53 52 42 C52 28 32 6 32 6 Z"
                fill="url(#inicioDropGrad)"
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
          Versión beta para el Taller de Investigación · Acceso separado por roles.
        </p>
      </div>
    </section>

    <!-- Mitad derecha: selector de tipo de acceso -->
    <section class="entry-selector">
      <div class="selector-card">
        <div class="selector-banner">
          <span class="eyebrow">BIENVENIDO A UNIKA</span>
          <h2>¿Cómo deseas ingresar?</h2>
          <p>Selecciona tu perfil para acceder de forma segura a tu espacio.</p>
        </div>

        <div class="role-options">
          <!-- Opción 1: Usuario / Habitante -->
          <button type="button" class="role-card role-user" @click="irA('usuario')">
            <div class="role-icon icon-cyan">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                <circle cx="12" cy="7" r="4" />
              </svg>
            </div>
            <div class="role-body">
              <div class="role-title-row">
                <strong>Soy Usuario / Habitante</strong>
                <span class="role-tag tag-user">Consulta</span>
              </div>
              <p>
                Revisa tu estado de cuenta, historial de pagos realizados y descarga tus recibos
                digitales.
              </p>
            </div>
            <div class="role-arrow">→</div>
          </button>

          <!-- Opción 2: Administrador / Comité -->
          <button type="button" class="role-card role-admin" @click="irA('admin')">
            <div class="role-icon icon-navy">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                <path d="M12 2L4 5v6c0 5.5 3.4 10.6 8 12 4.6-1.4 8-6.5 8-12V5l-8-3z" />
                <path d="M9 12l2 2 4-4" />
              </svg>
            </div>
            <div class="role-body">
              <div class="role-title-row">
                <strong>Soy Administrador</strong>
                <span class="role-tag tag-admin">Comité</span>
              </div>
              <p>
                Administra el padrón de tomas, registra cobros o abonos en caja y emite recibos
                oficiales.
              </p>
            </div>
            <div class="role-arrow">→</div>
          </button>
        </div>

        <div class="security-note">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
            <rect x="4" y="11" width="16" height="10" rx="2" />
            <path d="M8 11V7a4 4 0 0 1 8 0v4" />
          </svg>
          <span>
            El registro de nuevos administradores requiere un <strong>código de autorización</strong>
            del Comité de Agua.
          </span>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.entry-layout {
  display: flex;
  min-height: 100vh;
  width: 100%;
}

/* Mitad izquierda acuática */
.entry-info {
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

.entry-info h1 {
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

/* Mitad derecha: selector */
.entry-selector {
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

.selector-card {
  width: 100%;
  max-width: 460px;
  padding: 1rem;
}

.selector-banner {
  background: linear-gradient(120deg, #0d213d 0%, #104e75 65%, #157496 100%);
  color: #ffffff;
  border-radius: 20px;
  padding: 24px 24px 22px;
  margin-bottom: 1.5rem;
  box-shadow: 0 12px 26px rgba(11, 36, 71, 0.16);
}

.eyebrow {
  display: inline-block;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.1em;
  color: #67e8f9;
  margin-bottom: 6px;
}

.selector-banner h2 {
  font-size: 1.55rem;
  font-weight: 800;
  margin-bottom: 6px;
}

.selector-banner p {
  font-size: 0.88rem;
  color: #dbeafe;
  line-height: 1.45;
}

/* Tarjetas de rol */
.role-options {
  display: flex;
  flex-direction: column;
  gap: 14px;
  margin-bottom: 1.5rem;
}

.role-card {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 16px;
  text-align: left;
  padding: 20px 18px;
  border-radius: 18px;
  border: 1.5px solid #cbd5e1;
  background: rgba(255, 255, 255, 0.94);
  cursor: pointer;
  transition: all 0.2s ease;
  box-shadow: 0 6px 16px rgba(15, 23, 42, 0.05);
}

.role-card:hover {
  transform: translateY(-2px);
  border-color: #06b6d4;
  box-shadow: 0 12px 26px rgba(6, 182, 212, 0.18);
  background: #f8fdff;
}

.role-icon {
  width: 52px;
  height: 52px;
  border-radius: 15px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.role-icon svg {
  width: 26px;
  height: 26px;
}

.icon-cyan {
  background: linear-gradient(135deg, #cffafe, #bae6fd);
  color: #0369a1;
}

.icon-navy {
  background: linear-gradient(135deg, #0d213d, #125b78);
  color: #67e8f9;
}

.role-body {
  flex: 1;
}

.role-title-row {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 5px;
}

.role-title-row strong {
  font-size: 1.05rem;
  color: #0f172a;
}

.role-tag {
  font-size: 0.72rem;
  font-weight: 700;
  padding: 2px 9px;
  border-radius: 999px;
}

.tag-user {
  background: #e0f2fe;
  color: #0369a1;
}

.tag-admin {
  background: #dbeafe;
  color: #1e3a8a;
}

.role-body p {
  font-size: 0.84rem;
  color: #475569;
  line-height: 1.45;
}

.role-arrow {
  font-size: 1.3rem;
  font-weight: 700;
  color: #0284c7;
  transition: transform 0.2s ease;
}

.role-card:hover .role-arrow {
  transform: translateX(4px);
}

/* Nota de seguridad */
.security-note {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 13px 15px;
  border-radius: 14px;
  background: #f0f9ff;
  border: 1px solid #bae6fd;
  font-size: 0.82rem;
  color: #334155;
  line-height: 1.45;
}

.security-note svg {
  width: 18px;
  height: 18px;
  color: #0284c7;
  flex-shrink: 0;
  margin-top: 1px;
}

@media (max-width: 820px) {
  .entry-layout {
    flex-direction: column;
  }

  .entry-info {
    padding: 3rem 2rem;
  }

  .entry-info h1 {
    font-size: 2rem;
  }
}
</style>