"""
UNIKA - Simulador de Medidores IoT (Sin librerías externas)
Simula sensores de flujo (tipo YF-S201 + ESP32) enviando lecturas en tiempo real
al endpoint PHP de UNIKA (/api/registrar_consumo.php).

Uso:
    python simulador_iot.py
"""

import json
import random
import time
import urllib.request
import urllib.error

API_URL = "http://localhost:5173/api/registrar_consumo.php"
API_KEY = "UNIKA-IOT-2026"

# Tomas por defecto para el modo automático (puedes agregar o quitar cuentas)
TOMAS_DEMO = ["TOMA-001", "TOMA-002", "TOMA-003", "TOMA-004"]


def enviar_lectura(numero_cuenta: str, litros: float, origen: str = "Sensor IoT Python") -> None:
    payload = {
        "api_key": API_KEY,
        "numero_cuenta": numero_cuenta,
        "litros_nuevos": round(litros, 2),
        "origen": origen,
    }
    data = json.dumps(payload).encode("utf-8")
    req = urllib.request.Request(
        API_URL,
        data=data,
        headers={
            "Content-Type": "application/json",
            "X-API-Key": API_KEY,
        },
        method="POST",
    )

    try:
        with urllib.request.urlopen(req, timeout=8) as resp:
            body = json.loads(resp.read().decode("utf-8"))
            if body.get("ok"):
                acum = body.get("litros_acumulados", 0)
                lim = body.get("limite_litros_mes", 10000)
                extra = body.get("recargo_nuevo_aplicado", 0)
                estado = "ALERTA EXCEDIDO" if acum > lim else "NORMAL"
                print(
                    f"[OK] {numero_cuenta} | +{litros:,.0f} L -> Acumulado: {acum:,.0f} / {lim:,.0f} L "
                    f"| Estado: {estado}" + (f" | +${extra:.2f} MXN recargo!" if extra > 0 else "")
                )
            else:
                print(f"[ERROR] {numero_cuenta}: {body.get('message', 'Error desconocido')}")
    except urllib.error.HTTPError as e:
        detalle = e.read().decode("utf-8", errors="ignore")
        print(f"[HTTP {e.code}] {numero_cuenta}: {detalle}")
    except Exception as e:
        print(f"[CONEXIÓN] No se pudo conectar a {API_URL}: {e}")
        print("           Verifica que Docker y el frontend (localhost:5173) estén encendidos.")


def modo_automatico():
    print("\n=== TRANSMISIÓN IoT EN VIVO (Presiona Ctrl + C para detener) ===")
    print(f"Destino: {API_URL}")
    print(f"Tomas monitoreadas: {', '.join(TOMAS_DEMO)}\n")
    try:
        while True:
            toma = random.choice(TOMAS_DEMO)
            litros = random.choice([450, 750, 1200, 1850, 2400])
            enviar_lectura(toma, litros, origen="ESP32-Sim (Python)")
            time.sleep(3)
    except KeyboardInterrupt:
        print("\nTransmisión detenida por el usuario.\n")


def modo_manual():
    print("\n=== ENVÍO MANUAL A UNA TOMA ===")
    toma = input("Número de cuenta (ej. TOMA-001): ").strip().upper() or "TOMA-001"
    try:
        litros = float(input("Litros a inyectar (ej. 3500): ").strip() or "3500")
    except ValueError:
        print("Cantidad inválida.")
        return
    enviar_lectura(toma, litros, origen="Consola IoT Manual")


def main():
    print("==========================================")
    print("   UNIKA - Simulador de Medidores IoT     ")
    print("==========================================")
    while True:
        print("\nElige una opción:")
        print("  1) Transmisión automática en vivo (cada 3 segundos)")
        print("  2) Enviar lectura manual a una toma específica")
        print("  3) Salir")
        opcion = input("\nOpción [1/2/3]: ").strip()

        if opcion == "1":
            modo_automatico()
        elif opcion == "2":
            modo_manual()
        elif opcion == "3":
            print("Saliendo del simulador IoT...")
            break
        else:
            print("Opción no válida.")


if __name__ == "__main__":
    main()