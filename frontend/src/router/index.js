import { createRouter, createWebHistory } from 'vue-router'
import InicioView from '../views/InicioView.vue'
import LoginView from '../views/LoginView.vue'
import PortalUsuario from '../views/PortalUsuario.vue'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      name: 'inicio',
      component: InicioView
    },
    {
      path: '/login',
      redirect: '/'
    },
    {
      path: '/login/:modo',
      name: 'login',
      component: LoginView
    },
    {
      path: '/dashboard',
      name: 'dashboard',
      component: () => import('../views/DashboardAdmin.vue')
    },
    {
      path: '/portal',
      name: 'portal',
      component: PortalUsuario
    }
  ]
})

export default router