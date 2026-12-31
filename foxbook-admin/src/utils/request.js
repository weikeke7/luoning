import axios from 'axios'
import { message } from 'ant-design-vue'
import { useUserStore } from "@/stores/user.js"

// 创建axios实例
const request = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL, // 从环境变量获取API地址
  timeout: 10000,
  headers: {
    'Content-Type': 'application/json'
  }
})

// 请求拦截器
request.interceptors.request.use(
  config => {
    const userStore = useUserStore()
    const token = userStore.token
    if (token) {
      config.headers.authorization = token
    }
    return config
  },
  error => {
    return Promise.reject(error)
  }
)

// 响应拦截器
request.interceptors.response.use(
  response => {
    const { data } = response
    const userStore = useUserStore()

    if (data.code === 400) {
      message.error(data.message || '请求失败')

    } else if (data.code === 2001) {
      userStore.outLogin()
    } else if (data.code === 403) {
      message.warning(data.message)
    }

    return data
  },
  error => {
    console.error('响应错误:', error)

    // 网络错误或服务器错误
    if (error.response) {
      const { status, data } = error.response

      switch (status) {
        case 403:
          message.error('拒绝访问')
          break
        case 404:
          message.error('请求的资源不存在')
          break
        case 500:
          message.error('服务器内部错误')
          break
        default:
          message.error(data?.message || `请求失败 (${status})`)
      }
    } else if (error.request) {
      message.error('网络连接失败，请检查网络')
    } else {
      message.error('请求配置错误')
    }

    return Promise.reject(error)
  }
)

export default request