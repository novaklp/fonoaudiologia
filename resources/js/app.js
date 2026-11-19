import './bootstrap';
// Livewire provides Alpine. Sensitive pages are never cached by a service worker.
if ('serviceWorker' in navigator) { window.addEventListener('load',()=>navigator.serviceWorker.register('/sw.js').catch(()=>{})); }
