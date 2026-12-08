import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'

import { useAccountStore } from '@/stores/account'
import { useActiveShopStore } from '@/stores/activeShop'
import { useSessionStore } from '@/stores/session'
import { installGuards } from './guard'
import { homeOfPerson } from './home'

export const routes: RouteRecordRaw[] = [
  {
    // No screen of its own: without a session the sign-in page, with one the first screen of the role of the person.
    // The guard runs first, so a temporary password or a platform operator never reaches this redirect.
    path: '/',
    name: 'home',
    meta: { public: true },
    component: () => import('@/views/RootRedirectView.vue'),
    beforeEnter: () => (useSessionStore().isAuthenticated ? homeOfPerson() : { name: 'login' }),
  },
  {
    path: '/b/:enlace',
    name: 'shop',
    component: () => import('@/views/ShopView.vue'),
    meta: { public: true },
  },
  {
    // The shop is blocked for unpaid rent (RF-59, PL-08): what the customer sees instead of the shop. Public, like the shop.
    path: '/b/:enlace/no-disponible',
    name: 'shop-blocked',
    component: () => import('@/views/ShopBlockedView.vue'),
    meta: { public: true },
  },
  {
    path: '/b/:enlace/pago/:reserva',
    name: 'payment',
    component: () => import('@/views/PaymentView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/b/:enlace/reserva/:reserva/confirmada',
    name: 'booking-confirmed',
    component: () => import('@/views/BookingConfirmedView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/b/:enlace/bonos',
    name: 'vouchers',
    component: () => import('@/views/VouchersView.vue'),
    meta: { requiresAuth: true, blockedMode: 'customer-own' },
  },
  {
    path: '/b/:enlace/bonos/:bono/compra',
    name: 'voucher-purchase',
    component: () => import('@/views/VoucherPurchaseView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/b/:enlace/mis-reservas',
    name: 'my-bookings',
    component: () => import('@/views/MyBookingsView.vue'),
    meta: { requiresAuth: true, blockedMode: 'customer-own' },
  },
  {
    path: '/b/:enlace/mis-reservas/:reserva',
    name: 'booking-detail',
    component: () => import('@/views/BookingDetailView.vue'),
    meta: { requiresAuth: true, blockedMode: 'customer-own' },
  },
  {
    path: '/b/:enlace/lista-de-espera',
    name: 'waitlist',
    component: () => import('@/views/WaitlistView.vue'),
    meta: { requiresAuth: true, blockedMode: 'customer-own' },
  },
  {
    path: '/pago/retorno',
    name: 'payment-return',
    component: () => import('@/views/PaymentReturnView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/negocios',
    name: 'shops',
    component: () => import('@/views/ShopSelectView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/barberias',
    name: 'directory',
    component: () => import('@/views/DirectoryView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/ingresar',
    name: 'login',
    component: () => import('@/views/LoginView.vue'),
    meta: { public: true, guestOnly: true },
  },
  {
    path: '/registro',
    name: 'register',
    component: () => import('@/views/RegisterView.vue'),
    meta: { public: true, guestOnly: true },
  },
  {
    // Both are reachable with or without a session: the link of the email may be opened on any browser.
    path: '/olvide-mi-contrasena',
    name: 'forgot-password',
    component: () => import('@/views/ForgotPasswordView.vue'),
    meta: { public: true },
  },
  {
    path: '/restablecer-contrasena',
    name: 'reset-password',
    component: () => import('@/views/ResetPasswordView.vue'),
    meta: { public: true },
  },
  {
    // The link of the email of an invitation (RF-06): the person has no account yet, or may open it on any browser.
    path: '/aceptar-invitacion',
    name: 'accept-invitation',
    component: () => import('@/views/AcceptInvitationView.vue'),
    meta: { public: true },
  },
  {
    path: '/preferencias',
    name: 'preferences',
    component: () => import('@/views/PreferencesView.vue'),
    meta: { public: true },
    // With a session the same block lives in «Mi cuenta · Apariencia»; the old address still works.
    beforeEnter: () => (useSessionStore().isAuthenticated ? { name: 'account-appearance' } : true),
  },
  {
    path: '/cuenta',
    component: () => import('@/views/AccountView.vue'),
    meta: { requiresAuth: true },
    redirect: { name: 'account-data' },
    children: [
      {
        path: 'datos',
        name: 'account-data',
        component: () => import('@/views/account/AccountDataView.vue'),
      },
      {
        path: 'seguridad',
        name: 'account-security',
        component: () => import('@/views/account/AccountSecurityView.vue'),
      },
      {
        // Only the customer has reminders to choose (RF-47): the staff goes to Datos. The rule is the one
        // «Mi cuenta» uses for its bar: an active shop, confirmed by the list, means owner or collaborator.
        path: 'avisos',
        name: 'account-notices',
        component: () => import('@/views/account/AccountNoticesView.vue'),
        beforeEnter: async () => {
          // The operator has no reservations either: no reminders to choose.
          if (useAccountStore().platformOperator === true) return { name: 'account-data' }
          const shops = useActiveShopStore()
          if (shops.status === 'idle' && shops.activeId !== null) await shops.loadStaffShops()
          return shops.active === null ? true : { name: 'account-data' }
        },
      },
      {
        path: 'apariencia',
        name: 'account-appearance',
        component: () => import('@/views/account/AccountAppearanceView.vue'),
      },
    ],
  },
  {
    // The frame of the platform operator (#303, RF-55): its own navigation, no shop selector. The address is open to any
    // session; whoever is not an operator reads «acceso denegado» (the API answers 403) and sees none of its links.
    path: '/plataforma',
    component: () => import('@/views/PlatformView.vue'),
    meta: { requiresAuth: true, platform: true },
    redirect: { name: 'platform-shops' },
    children: [
      {
        path: 'barberias',
        name: 'platform-shops',
        component: () => import('@/views/PlatformShopsView.vue'),
      },
      // «nueva» before `:inquilino`, so it is never read as the id of a shop.
      {
        path: 'barberias/nueva',
        name: 'platform-shop-new',
        component: () => import('@/views/PlatformShopFormView.vue'),
      },
      {
        path: 'barberias/:inquilino',
        name: 'platform-shop',
        component: () => import('@/views/PlatformShopDetailView.vue'),
      },
    ],
  },
  {
    // The agenda of a shop (#78): the reservation panel is a child route, so it has its own address.
    path: '/barberias/:barberia/agenda',
    name: 'staff-agenda',
    component: () => import('@/views/StaffAgendaView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true },
    children: [
      {
        path: ':reserva',
        name: 'staff-reservation',
        component: () => import('@/components/ReservationPanel.vue'),
      },
    ],
  },
  {
    // «Alquiler» (#308, RF-59): the only screen the owner of a blocked shop reaches, also open when the shop works. The
    // collaborator has no way in: the notice of the block is theirs.
    path: '/barberias/:barberia/alquiler',
    name: 'staff-rent',
    component: () => import('@/views/StaffRentView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true, blockedOk: true },
  },
  {
    // The collaborator of a blocked shop reaches nothing of it (RF-59, PL-08): every route of the shop leads here.
    path: '/barberias/:barberia/bloqueada',
    name: 'staff-blocked',
    component: () => import('@/views/StaffBlockedView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, blockedOk: true },
  },
  {
    // «Reserva asistida» (#102, RF-12): only the owner registers a reservation for a person without an account. It has
    // its own address, outside `/agenda`, so it is never read as the id of a reservation of the panel.
    path: '/barberias/:barberia/reserva-asistida',
    name: 'staff-assisted-booking',
    component: () => import('@/views/AssistedBookingView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
  },
  {
    // The services of a shop (#76, RF-03): only the owner. The form has its own address, new and edit.
    path: '/barberias/:barberia/servicios',
    name: 'staff-services',
    component: () => import('@/views/StaffServicesView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
  },
  {
    path: '/barberias/:barberia/servicios/nuevo',
    name: 'staff-service-new',
    component: () => import('@/views/StaffServiceFormView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
  },
  {
    path: '/barberias/:barberia/servicios/:servicio',
    name: 'staff-service-edit',
    component: () => import('@/views/StaffServiceFormView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
  },
  {
    // «Equipo» (#76, RF-04): only the owner. Each section is a child route; `staff-team` is the schedule of the
    // shop and «Colaboradores» joins as another child (entrega 3), so the navbar link points to the first one.
    path: '/barberias/:barberia/equipo',
    component: () => import('@/views/StaffTeamView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
    children: [
      {
        path: '',
        name: 'staff-team',
        component: () => import('@/views/TeamScheduleView.vue'),
      },
      {
        path: 'colaboradores',
        name: 'staff-team-members',
        component: () => import('@/views/TeamMembersView.vue'),
      },
      // Static paths before `:colaborador`, so «nuevo» and «mi-perfil» are never read as an id.
      {
        path: 'colaboradores/nuevo',
        name: 'staff-team-member-new',
        component: () => import('@/views/TeamMemberFormView.vue'),
      },
      {
        path: 'colaboradores/mi-perfil',
        name: 'staff-team-own-profile',
        component: () => import('@/views/TeamMemberFormView.vue'),
      },
      {
        path: 'colaboradores/:colaborador',
        name: 'staff-team-member-edit',
        component: () => import('@/views/TeamMemberFormView.vue'),
      },
      {
        // Invite by email, the pending ones and cancelling them (#100, RF-06).
        path: 'invitaciones',
        name: 'staff-team-invitations',
        component: () => import('@/views/TeamInvitationsView.vue'),
      },
      {
        // Block the agenda of a collaborator by hours or by days, and the reservations to resolve (#101, RF-07).
        path: 'bloqueos',
        name: 'staff-team-absences',
        component: () => import('@/views/TeamAbsencesView.vue'),
      },
    ],
  },
  {
    // «Bonos» (#111, RF-26, RF-29): only the owner. The list of the shop and the sold ones are child routes, as in
    // «Equipo»; the form has its own address, new and edit, and «nuevo» goes before `:bono` so it is never read as an id.
    path: '/barberias/:barberia/bonos',
    component: () => import('@/views/StaffVouchersView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
    children: [
      {
        path: '',
        name: 'staff-vouchers',
        component: () => import('@/views/VoucherDefinitionsView.vue'),
      },
      {
        path: 'vendidos',
        name: 'staff-vouchers-sold',
        component: () => import('@/views/SoldVouchersView.vue'),
      },
    ],
  },
  {
    path: '/barberias/:barberia/bonos/nuevo',
    name: 'staff-voucher-new',
    component: () => import('@/views/VoucherDefinitionFormView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
  },
  {
    path: '/barberias/:barberia/bonos/:bono',
    name: 'staff-voucher-edit',
    component: () => import('@/views/VoucherDefinitionFormView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
  },
  {
    // «Ingresos» (#114, RF-25): only the owner. One screen; «Reembolsos» (lámina 38) is not built and has no route.
    path: '/barberias/:barberia/ingresos',
    name: 'staff-income',
    component: () => import('@/views/StaffIncomeView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
  },
  {
    // «Configuración» (#77, RF-01, RF-08, RF-09): only the owner. Each section is a child route, as in «Equipo».
    path: '/barberias/:barberia/configuracion',
    component: () => import('@/views/StaffSettingsView.vue'),
    meta: { requiresAuth: true, requiresStaffShop: true, requiresOwner: true },
    children: [
      {
        path: '',
        name: 'staff-settings',
        component: () => import('@/views/SettingsPublicView.vue'),
      },
      {
        path: 'cobro',
        name: 'staff-settings-billing',
        component: () => import('@/views/SettingsBillingView.vue'),
      },
    ],
  },
  {
    path: '/cambiar-contrasena',
    name: 'password-change',
    component: () => import('@/views/PasswordChangeView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/terminos',
    name: 'terms',
    component: () => import('@/views/TermsView.vue'),
    meta: { public: true },
  },
  {
    path: '/privacidad',
    name: 'privacy',
    component: () => import('@/views/PrivacyView.vue'),
    meta: { public: true },
  },
]

// The component catalog only exists in development; the build drops this branch.
if (import.meta.env.DEV) {
  routes.push({
    path: '/componentes',
    name: 'catalog',
    component: () => import('@/views/CatalogView.vue'),
  })
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

installGuards(router)

export default router
