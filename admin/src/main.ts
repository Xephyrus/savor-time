import { createPinia } from 'pinia'
import { createApp, nextTick } from 'vue'
import { ElLoading } from 'element-plus'
import 'element-plus/dist/index.css'
import App from './App.vue'
import router from './router'
import './style.css' // tokens + Element theme overrides after element-plus css

const BOOT_LOADING_HOLD_MS = 500
const app = createApp(App)

app.use(createPinia())
app.use(router)
app.use(ElLoading)
app.mount('#app')

void router.isReady().then(async () => {
  await nextTick()
  const bootLoading = document.getElementById('boot-loading')
  if (!bootLoading) return

  window.setTimeout(() => {
    requestAnimationFrame(() => {
      bootLoading.classList.add('is-hidden')
      bootLoading.setAttribute('aria-hidden', 'true')
    })
  }, BOOT_LOADING_HOLD_MS)
})
