// Le serveur de dev Angular relaie /api vers Symfony : pas de souci de CORS en développement.
// Docker : API_URL=http://api:8000 (voir compose.yaml). Sans Docker : http://localhost:8000.
module.exports = {
  '/api': {
    target: process.env.API_URL || 'http://localhost:8000',
    secure: false,
    changeOrigin: true,
  },
};
