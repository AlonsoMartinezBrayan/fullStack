import { ref } from 'vue'

export const user = ref(null)

export async function login(correo, password) {
    const response = await fetch('/api/login.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify({ correo, password })
    })

    const data = await response.json()

    if (!response.ok || !data.ok) {
        throw new Error(data.message || 'Error al iniciar sesión')
    }

    user.value = data.user
    return data.user
}