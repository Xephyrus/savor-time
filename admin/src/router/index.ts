import { createRouter, createWebHistory } from 'vue-router'
import AdminLayout from '@/layouts/AdminLayout.vue'
import KdsView from '@/views/KdsView.vue'
import { useAuthStore } from '@/stores/auth'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/LoginView.vue'),
      meta: { title: '员工登录', public: true },
    },
    {
      path: '/',
      component: AdminLayout,
      redirect: '/dashboard',
      children: [
        {
          path: 'dashboard',
          name: 'dashboard',
          component: () => import('@/views/DashboardView.vue'),
          meta: { title: '经营概览', permission: 'reports.view' },
        },
        {
          path: 'orders',
          name: 'orders',
          component: () => import('@/views/OrdersView.vue'),
          meta: { title: '订单工作台', permission: 'orders.view' },
        },
        {
          path: 'kds',
          name: 'kds',
          // Eager: avoids blank frame while the async chunk loads under a page swap.
          component: KdsView,
          meta: { title: 'KDS 出餐看板', permission: 'orders.view', pageTransition: false },
        },
        {
          path: 'tables',
          name: 'tables',
          component: () => import('@/views/TablesView.vue'),
          meta: { title: '桌台管理', permission: 'tables.manage' },
        },
        {
          path: 'menu',
          name: 'menu',
          component: () => import('@/views/MenuManageView.vue'),
          meta: { title: '菜单管理', permission: 'menu.manage' },
        },
        {
          path: 'coupons',
          name: 'coupons',
          component: () => import('@/views/CouponsView.vue'),
          meta: { title: '优惠券管理', permission: 'marketing.manage' },
        },
        {
          path: 'print-jobs',
          name: 'print-jobs',
          component: () => import('@/views/PrintJobsView.vue'),
          meta: { title: '打印任务', permission: 'orders.view' },
        },
        {
          path: 'reports',
          name: 'reports',
          component: () => import('@/views/ReportsView.vue'),
          meta: { title: '经营报表', permission: 'reports.view' },
        },
        {
          path: 'staff',
          name: 'staff',
          component: () => import('@/views/StaffView.vue'),
          meta: { title: '员工管理', permission: 'staff.manage' },
        },
        {
          path: 'store-settings',
          name: 'store-settings',
          component: () => import('@/views/StoreSettingsView.vue'),
          meta: { title: '门店设置', permission: 'staff.manage' },
        },
        {
          path: 'reviews',
          name: 'reviews',
          component: () => import('@/views/ReviewsView.vue'),
          meta: { title: '评价管理', permission: 'orders.view' },
        },
        {
          path: 'shifts',
          name: 'shifts',
          component: () => import('@/views/ShiftsView.vue'),
          meta: { title: '交接班', permission: 'orders.view' },
        },
        {
          path: 'members',
          name: 'members',
          component: () => import('@/views/MembersView.vue'),
          meta: { title: '会员储值', permission: 'marketing.manage' },
        },
        {
          path: 'refund-applications',
          name: 'refund-applications',
          component: () => import('@/views/RefundApplicationsView.vue'),
          meta: { title: '退款申请', permission: 'orders.refund' },
        },
      ],
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('@/views/NotFoundView.vue'),
      meta: { title: '页面不存在', public: true },
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (to.meta.public) {
    if (to.name === 'login' && auth.isAuthenticated) {
      if (!auth.loaded) {
        try {
          await auth.fetchMe()
        } catch {
          return true
        }
      }

      return auth.firstAllowedPath()
    }

    return true
  }

  if (!auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (!auth.loaded) {
    try {
      await auth.fetchMe()
    } catch {
      return { name: 'login', query: { redirect: to.fullPath } }
    }
  }

  const permission = typeof to.meta.permission === 'string' ? to.meta.permission : undefined

  if (permission && !auth.can(permission)) {
    const fallback = auth.firstAllowedPath()

    if (fallback !== '/login' && fallback !== to.path) {
      return fallback
    }

    return { name: 'login' }
  }

  return true
})

router.afterEach((to) => {
  const title = typeof to.meta.title === 'string' ? to.meta.title : ''
  document.title = title ? `${title} · SavorTime 管理后台` : 'SavorTime 管理后台'
})

export default router
