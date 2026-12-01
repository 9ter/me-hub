import { createRouter, createWebHistory } from 'vue-router'
import { checkAuth } from './store'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  scrollBehavior: () => ({ top: 0 }),
  routes: [
    { path: '/', name: 'home', component: () => import('./views/public/Home.vue') },
    { path: '/request', name: 'request', component: () => import('./views/public/RequestForm.vue') },
    { path: '/m/:code', name: 'machine', component: () => import('./views/public/MachineView.vue'), props: true },
    { path: '/sign', name: 'sign', component: () => import('./views/public/Sign.vue') },
    { path: '/track/:no?', name: 'track', component: () => import('./views/public/Track.vue'), props: true },
    { path: '/admin/login', name: 'login', component: () => import('./views/admin/Login.vue') },
    {
      path: '/admin/tickets/:id(\\d+)/print',
      name: 'ticket-print',
      component: () => import('./views/admin/TicketPrint.vue'),
      props: (r) => ({ id: Number(r.params.id) }),
      meta: { admin: true, paper: true },
    },
    { path: '/admin/print/blank', name: 'blank-print', component: () => import('./views/admin/TicketPrint.vue'), meta: { admin: true, paper: true } },
    { path: '/admin/machines/qr', name: 'machine-qr', component: () => import('./views/admin/MachineQr.vue'), meta: { admin: true, paper: true } },
    {
      path: '/admin',
      component: () => import('./views/admin/AdminLayout.vue'),
      meta: { admin: true },
      children: [
        { path: '', name: 'dashboard', component: () => import('./views/admin/Dashboard.vue') },
        { path: 'tickets', name: 'tickets', component: () => import('./views/admin/Tickets.vue') },
        { path: 'tickets/new', name: 'ticket-new', component: () => import('./views/public/RequestForm.vue'), props: { adminMode: true } },
        { path: 'tickets/:id(\\d+)', name: 'ticket', component: () => import('./views/admin/TicketDetail.vue'), props: (r) => ({ id: Number(r.params.id) }) },
        { path: 'machines', name: 'machines', component: () => import('./views/admin/Machines.vue') },
        { path: 'machines/:id(\\d+)', name: 'machine-detail', component: () => import('./views/admin/MachineDetail.vue'), props: (r) => ({ id: Number(r.params.id) }) },
        { path: 'employees', name: 'employees', component: () => import('./views/admin/Employees.vue') },
        { path: 'technicians', name: 'technicians', component: () => import('./views/admin/Technicians.vue') },
        { path: 'admins', name: 'admins', component: () => import('./views/admin/Admins.vue') },
        { path: 'profile', name: 'profile', component: () => import('./views/admin/Profile.vue') },
      ],
    },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach(async (to) => {
  if (to.matched.some((r) => r.meta.admin)) {
    if (!(await checkAuth())) return { name: 'login', query: { next: to.fullPath } }
  }
  if (to.name === 'login' && (await checkAuth())) return { name: 'dashboard' }
})

export default router
