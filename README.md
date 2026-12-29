# Redes Sociales Manager

Redacta una vez y publica en X, Facebook, Instagram, Threads, LinkedIn, Bluesky y
Discord. Incluye calendario, cola de publicación, bandeja de respuestas y mensajes,
estadísticas con informes, campañas y contactos, equipos por espacio de trabajo y API.

- **Poner en producción:** [DESPLIEGUE.md](DESPLIEGUE.md)
- **Producto y decisiones:** [PROYECTO.md](PROYECTO.md),
  [ARQUITECTURA_PRODUCTO.md](ARQUITECTURA_PRODUCTO.md),
  [PLAN_IMPLEMENTACION.md](PLAN_IMPLEMENTACION.md)

## Desarrollo

Requiere PHP 8.5, Composer y Bun.

```bash
composer setup
composer run dev
composer ci:check   # estilo, tipos y pruebas
```

El código está en inglés y la interfaz se traduce al compilar con
`resources/js/i18n/es.json`; los textos del servidor están en `lang/es.json`. Si
añades un texto visible, añade también su traducción. La marca y el idioma se cambian
con `APP_NAME`, `VITE_APP_NAME`, `APP_LOCALE` y `VITE_APP_LOCALE`.

## Licencia

Versión modificada de [Shoutrrr](https://github.com/coollabsio/shoutrrr),
© 2026 coolLabs Solutions Kft., bajo [Apache 2.0](LICENSE). Consulta [NOTICE](NOTICE).
