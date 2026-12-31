import App from './App'
import { createSSRApp } from 'vue'
import * as Pinia from 'pinia';
import './uni_modules/tdesign-uniapp/components/theme.css';
import './styles/tdesign-theme.scss';

export function createApp() {
  const app = createSSRApp(App)
  app.use(Pinia.createPinia());
  
  return {
    app,
    Pinia
  }
}