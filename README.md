# Veterinaria Shilito's — Sitio Completo con Cuentas de Usuario

## Contenido de la carpeta `veterinaria_shilitos_v2`:
- `index.html`: Tu sitio completo de **Veterinaria Shilito's** (Servicios, Agendar Cita con descuentos dinámicos, Citas Registradas con buscador y filtros, ShiloPuntos con canje y Contacto WhatsApp) integrando de forma natural la sección **Cuenta de Usuario** (Crear cuenta, Iniciar sesión, Editar mis datos y Eliminar cuenta).
- `estilos.css`: Hoja de estilos original con los ajustes integrados para el botón de cuenta en el encabezado y la tarjeta de usuario.
- `config.php`: Configuración PDO para MySQL y respaldo automático JSON (`data_store.json`) con soporte para usuarios y citas.
- `api.php`: Endpoints REST listos para trabajar tanto con respaldo local como con MySQL (`registrar_usuario`, `iniciar_sesion`, `actualizar_usuario`, `eliminar_usuario`, además de citas y puntos).
- `README.md`: Guía rápida de archivos.

## Próximo paso (Base de datos MySQL):
El sitio ya funciona de inmediato sin crear nada en MySQL todavía. Cuando me indiques, armamos el `database.sql` actualizado con la tabla `usuarios` y lo conectamos en XAMPP/phpMyAdmin.
