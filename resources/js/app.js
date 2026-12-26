import '@fontsource-variable/archivo/wdth.css';
import '../css/app.css';
import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';
import { get, session } from './api';
import { lists } from './lists';

const any = Object.keys(lists).join('|');
const router = createRouter({
    history: createWebHistory(),
    scrollBehavior: (to, from, saved) => saved ?? (to.path === from.path ? {} : { top: 0 }),
    routes: [
        { path: '/', component: () => import('./pages/Home.vue') },
        { path: '/imports', component: () => import('./pages/Imports.vue') },
        { path: '/imports/:id(\\d+)', component: () => import('./pages/ImportPage.vue') },
        { path: '/logins', component: () => import('./pages/Logins.vue') },
        { path: '/invoices/new', component: () => import('./pages/InvoicePage.vue') },
        { path: '/invoices/:id(\\d+)', component: () => import('./pages/InvoicePage.vue') },
        { path: `/:list(${any})`, component: () => import('./pages/ListPage.vue') },
        { path: '/:list(customers|jobs|quotes)/new', component: () => import('./pages/NewRecord.vue') },
        { path: `/:list(${any})/:id(\\d+)`, component: () => import('./pages/RecordPage.vue') },
        { path: '/:rest(.*)', component: () => import('./pages/Missing.vue') },
    ],
});

get('session').then((u) => (session.user = u), () => {}).finally(() => (session.ready = true));
createApp(App).use(router).mount('#app');
