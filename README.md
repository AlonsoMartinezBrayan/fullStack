# 💧 UNIKA — Control Claro del Agua

Plataforma web **Full-Stack** para la administración de tomas domiciliarias, control de adeudos, cobros/abonos, emisión de recibos digitales en PDF y monitoreo de consumo mediante telemetría **IoT**, diseñada para comités comunitarios de agua potable (Delegación Álvaro Obregón — Ejido El Lobo y Anexas, Ciudad Valles, S.L.P.).

---

## 🚀 Características Principales

### 🏛️ Panel del Administrador (`/dashboard`)
* **Adeudos y pagos:** Indicadores KPI en tiempo real, filtros por estado (*Todos*, *Con adeudo*, *Al corriente*, *Abonos parciales*), cobro por meses seleccionados o abono libre con cálculo automático de saldo restante.
* **Gestión de clientes:** Padrón completo con buscador instantáneo y registro de nuevos usuarios con asignación automática de número de cuenta (`TOMA-XXX`).
* **Recibos digitales y filtro por periodo:** Consulta optimizada en MySQL por **Mes** y **Año** (para evitar saturar el historial), vista previa y generación de comprobantes listos para imprimir o guardar en **PDF** con folio único.
* **Medidores IoT y cobro por excedente:** Monitoreo por toma con barras de nivel de agua (*Normal*, *Cerca del límite*, *Excedido*), límite mensual editable (`10,000 L` incluidos en cuota base por defecto) y recargo automático (`$5.00 MXN` por cada `1,000 L` excedidos). Al liquidar la cuenta en `$0.00`, el medidor se reinicia automáticamente a `0 L`.

### 🏡 Portal del Habitante (`/portal`)
* Consulta en tiempo real del estado de la toma, saldo pendiente y cuota mensual.
* Tarjeta **Mi medidor automático** con litros consumidos, porcentaje del límite y alerta de excedente.
* Historial de pagos y descarga/impresión de recibos oficiales filtrados por **Mes** y **Año**.

### 🎨 Interfaz y Experiencia de Usuario
* Identidad visual acuática con animaciones CSS ligeras (`aquatic-animations.css`).
* **Diseño responsivo** adaptable a computadoras, tablets y teléfonos móviles.

---

## 🛠️ Stack Tecnológico

| Capa | Tecnología |
| :--- | :--- |
| **Frontend** | Vue.js 3, Vite, Vue Router, CSS3 Responsivo |
| **Backend** | PHP 8 (API REST JSON, sesiones, PDO) |
| **Base de Datos** | MySQL 8 (`appdb`) |
| **Infraestructura** | Docker & Docker Compose |
| **Simulador IoT** | Python 3 (librería estándar `urllib`, sin dependencias externas) |

---

## 📂 Estructura del Proyecto

```text
fullStack/
├── backend/
│   └── api/                  # Endpoints PHP (auth, dashboard, clientes, recibos, consumo IoT)
├── database/
│   └── 07_medidores.sql      # Tablas de configuración, lecturas y telemetría IoT
├── frontend/
│   └── src/
│       ├── views/            # InicioView, LoginView, DashboardAdmin, PortalUsuario
│       └── aquatic-animations.css
├── compose.yaml              # Orquestación de contenedores (Frontend, Backend, MySQL)
├── simulador_iot.py          # Simulador de sensores de flujo por consola
├── .env.example              # Plantilla de variables de entorno
└── README.md
```

---

## ⚙️ Instalación y Puesta en Marcha (Docker)

### Requisitos previos
* [Docker Desktop](https://www.docker.com/products/docker-desktop/) en ejecución.
* [Python 3](https://www.python.org/) *(opcional, solo para ejecutar el simulador IoT en terminal)*.

### Pasos para iniciar
1. Clona el repositorio y entra a la carpeta del proyecto:
   ```bash
   git clone [https://github.com/AlonsoMartinezBrayan/fullStack.git](https://github.com/AlonsoMartinezBrayan/fullStack.git)
   cd fullStack
   ```
2. Levanta los contenedores con Docker Compose:
   ```bash
   docker compose up -d
   ```
3. *(Opcional)* Si deseas crear manualmente las tablas de medidores IoT en MySQL (también se crean automáticamente al abrir el módulo **Medidores IoT**):
   ```powershell
   Get-Content database\07_medidores.sql | docker compose exec -T db mysql -uappuser -pappsecret appdb
   ```
4. Abre la aplicación en tu navegador:
   * **Portada principal:** `http://localhost:5173`
   * **Acceso Administrador:** `http://localhost:5173/login/admin`
   * **Acceso Habitante:** `http://localhost:5173/login/usuario`

---

## 🔑 Accesos y Claves de Prueba

* **Usuario administrador inicial:** `admin` *(con la contraseña configurada en el entorno local)*.
* **Código para registrar nuevos administradores:** `UNIKA-2026`
* **Cuentas de habitantes de ejemplo:** `maria.hernandez@ejido.local`, `juan.martinez@ejido.local`, `rosa.ramirez@ejido.local` *(o cualquier cliente registrado desde el módulo Clientes)*.
* **API Key para telemetría IoT externa:** `UNIKA-IOT-2026`

---

## 📡 Uso del Simulador IoT (`simulador_iot.py`)

El endpoint `POST /api/registrar_consumo.php` acepta paquetes JSON de telemetría tanto desde el panel web como desde dispositivos externos (Python o microcontroladores como ESP32 con sensor de flujo YF-S201).

Con los contenedores de Docker encendidos, ejecuta en la raíz del proyecto:

```powershell
python simulador_iot.py
```
*(En Windows también puedes usar `py simulador_iot.py`)*

* **Opción 1:** Transmisión automática en vivo cada 3 segundos hacia las tomas registradas.
* **Opción 2:** Envío manual de litros a una toma específica (ej. `TOMA-001`).

Ejemplo de payload JSON aceptado por la API:
```json
{
  "api_key": "UNIKA-IOT-2026",
  "numero_cuenta": "TOMA-001",
  "litros_nuevos": 3500,
  "origen": "ESP32-Sim (Python)"
}
```

---

## 🔒 Seguridad Implementada

* **Protección contra Inyección SQL (SQLi):** Todas las consultas a MySQL utilizan sentencias preparadas con **PDO** (`prepare` / `execute` con parámetros enlazados).
* **Cifrado de contraseñas:** Almacenamiento con hash **BCRYPT** y validación en servidor mediante `password_verify()`.
* **Control de acceso basado en roles (RBAC):** Verificación de sesión activa y separación estricta entre el rol *Administrador* (`id_rol = 1`) y *Habitante* (`id_rol = 2`).
* **Autorización de registros y telemetría:** Validación con `hash_equals()` para el código de registro administrativo (`UNIKA-2026`) y la API Key de sensores IoT (`UNIKA-IOT-2026`).

---

## 👨‍💻 Autor

**Brayan Alonso Martínez**  
Ingeniería en Sistemas Computacionales — Proyecto Full-Stack UNIKA