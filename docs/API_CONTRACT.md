# Contrato REST API — NutriCampus (`nutricampus-api`)

Documentación oficial de integración para el equipo cliente: **David** (Flutter UI) y **Walter** (Geolocalización GPS / QA).

---

## 1. URLs Base y Headers Generales

| Entorno | URL Base | Notas |
|---|---|---|
| Producción HTTPS (principal) | `https://13-185-33-65.sslip.io` | Certificado SSL gestionado en EC2 (`us-east-2`) |
| Producción HTTP (respaldo) | `http://13.185.33.65` | Usar si una red institucional/Fortinet filtra `sslip.io` |
| Desarrollo local | `http://127.0.0.1:8000` | `php artisan serve` |

**Headers estándar en toda petición:**
- `Accept: application/json`
- `Content-Type: application/json` (o `multipart/form-data` en `POST /api/escaneos` con foto)
- `Authorization: Bearer <token>` (en endpoints protegidos y en `POST /api/escaneos` autenticado)
- `X-Device-Id: <uuid-del-dispositivo>` (recomendado en Flutter para **Modo Invitado**; evita colisiones de cuota por NAT en el Wi-Fi de la UNA Puno)

---

## 2. Credenciales Demo (Seeders Idempotentes)

| Rol | Correo | Contraseña | Estado |
|---|---|---|---|
| `Encargado` | `encargado@unap.edu.pe` | `NutriCampus2026!` | Verificado (`email_verified_at != null`) |
| `Estudiante` | `estudiante@est.unap.edu.pe` | `NutriCampus2026!` | Verificado (`email_verified_at != null`) |

---

## 3. Catálogo Completo de Endpoints (18 rutas `/api/*`)

| Método | Ruta | Auth / Rol | Descripción | Códigos HTTP |
|---|---|---|---|---|
| `GET` | `/api/health` | Público | Estado de salud de la API | `200` |
| `POST` | `/api/register` | Público | Registro institucional UNA Puno + envío OTP (6 dígitos) | `201`, `403`, `422`, `503` |
| `POST` | `/api/verify-email` | Público | Verifica OTP (máx. 5 intentos, 15 min) y emite token Sanctum | `200`, `404`, `409`, `422`, `429` |
| `POST` | `/api/resend-code` | Público (`throttle:3,15`) | Reenvía nuevo OTP de 6 dígitos al correo | `200`, `404`, `409`, `422`, `429`, `503` |
| `POST` | `/api/login` | Público | Inicia sesión y emite token Sanctum | `200`, `401`, `403`, `422` |
| `POST` | `/api/logout` | `auth:sanctum` | Revoca el token Bearer actual | `200`, `401` |
| `GET` | `/api/me` | `auth:sanctum` | Perfil del usuario autenticado | `200`, `401` |
| `GET` | `/api/menus` | Público | Lista menús con filtros opcionales `?fecha=` y `?turno=` | `200`, `422` |
| `GET` | `/api/menus/hoy` | Público | Programación vigente de hoy (`America/Lima`) por turno | `200` |
| `POST` | `/api/menus` | `auth:sanctum` + `role:Encargado` | Publica menú diario (`platos[]` o `plato_principal`) | `201`, `401`, `403`, `409`, `422` |
| `PUT` | `/api/menus/{id}` | `auth:sanctum` + `role:Encargado` | Actualiza menú y reemplaza sus platos | `200`, `401`, `403`, `404`, `409`, `422` |
| `DELETE` | `/api/menus/{id}` | `auth:sanctum` + `role:Encargado` | Elimina menú y sus platos | `200`, `401`, `403`, `404` |
| `GET` | `/api/zonas-campus` | Público | Polígono activo de Ciudad Universitaria UNA Puno (`15 m`) | `200`, `404` |
| `POST` | `/api/zonas-campus/validar` | Público | Valida `{latitud, longitud}` contra el polígono + `15 m` | `200`, `404`, `422` |
| `POST` | `/api/escaneos` | Híbrido (`Bearer` opcional / Invitado) | Escáner nutricional IA (guarda historial si hay token) | `200`, `403`, `422`, `429`, `503` |
| `GET` | `/api/historial` | `auth:sanctum` | Lista análisis nutricionales propios (`?limite=50`) | `200`, `401` |
| `GET` | `/api/historial/{id}` | `auth:sanctum` | Detalle de análisis propio (`404` anti-IDOR) | `200`, `401`, `404` |
| `DELETE` | `/api/historial/{id}` | `auth:sanctum` | Elimina análisis propio (`404` anti-IDOR) | `200`, `401`, `404` |

---

## 4. Formato Uniforme de Errores

Todas las rutas bajo `/api/*` responden siempre en JSON (nunca HTML):

```json
{
  "estado": "ERROR",
  "mensaje": "Descripción clara del motivo del error."
}
```

- **`401 Unauthorized`**: token ausente, inválido o revocado.
- **`403 Forbidden`**: rol sin permiso (ej. `Estudiante` intentando `POST /api/menus`), cuenta con verificación OTP pendiente en `/login` (`verificacion_pendiente: true`), código de encargado inválido, o modo invitado fuera del campus UNA Puno.
- **`404 Not Found`**: recurso inexistente o perteneciente a otro usuario (anti-IDOR en `/api/historial/{id}`).
- **`409 Conflict`**: intento de crear menú duplicado para una misma `(fecha, turno)` (incluye `menu_id` existente) o verificar un correo ya verificado.
- **`422 Unprocessable Entity`**: error de validación en campos de entrada o imagen.
- **`429 Too Many Requests`**: límite de 5 intentos erróneos de OTP, límite de `resend-code` (3 en 15 min) o cuota de modo invitado (3 escaneos por 60 min).
- **`503 Service Unavailable`**: fallo temporal al enviar el correo OTP (el registro hace rollback automático en BD).

---

## 5. Detalle por Módulo

### 5.1 Health Check (`GET /api/health`)

**Respuesta `200 OK`:**
```json
{
  "estado": "OK",
  "servicio": "nutricampus-api",
  "timestamp": "2026-12-12T16:30:00-05:00"
}
```

---

### 5.2 Autenticación Institucional UNA Puno y Verificación OTP (`RF01`, `RF02`, `RNF04`)

**Reglas de dominio y rol:**
- Solo se admiten correos institucionales `@unap.edu.pe`, `@est.unap.edu.pe` y `@epg.unap.edu.pe`.
- Correos `@est.unap.edu.pe` solo pueden registrarse con `rol: "Estudiante"`.
- Roles permitidos en registro abierto: `Estudiante`, `Docente`, `Administrativo`.
- El rol `Encargado` requiere además `codigo_encargado` válido configurado en el servidor (`403` si falta o no coincide).
- Si un correo se registró antes pero aún no verificó su OTP, un nuevo `POST /api/register` actualiza sus datos/contraseña, genera un nuevo OTP y lo reenvía.

#### `POST /api/register`
**Request:**
```json
{
  "nombres": "Juan Carlos",
  "apellidos": "Quispe Mamani",
  "correo": "jquispe@est.unap.edu.pe",
  "rol": "Estudiante",
  "password": "Password123!"
}
```
**Respuesta `201 Created`:**
```json
{
  "estado": "OK",
  "verificacion_pendiente": true,
  "mensaje": "Registro iniciado. Ingrese el código de 6 dígitos enviado a su correo institucional.",
  "usuario": {
    "id": 3,
    "nombre_completo": "Juan Carlos Quispe Mamani",
    "correo": "jquispe@est.unap.edu.pe",
    "rol": "Estudiante"
  }
}
```

#### `POST /api/verify-email`
**Request:**
```json
{
  "correo": "jquispe@est.unap.edu.pe",
  "codigo": "482910"
}
```
**Respuesta `200 OK`:**
```json
{
  "estado": "OK",
  "mensaje": "Correo verificado correctamente.",
  "token": "1|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
  "usuario": {
    "id": 3,
    "nombre_completo": "Juan Carlos Quispe Mamani",
    "correo": "jquispe@est.unap.edu.pe",
    "rol": "Estudiante"
  }
}
```

#### `POST /api/resend-code`
**Request:** `{ "correo": "jquispe@est.unap.edu.pe" }`
**Respuesta `200 OK`:**
```json
{
  "estado": "OK",
  "verificacion_pendiente": true,
  "mensaje": "Se ha enviado un nuevo código de verificación a su correo institucional."
}
```

#### `POST /api/login`
Acepta `correo` o `email`.
**Request:**
```json
{
  "correo": "estudiante@est.unap.edu.pe",
  "password": "NutriCampus2026!"
}
```
**Respuesta `200 OK`:**
```json
{
  "estado": "OK",
  "mensaje": "Inicio de sesión exitoso.",
  "token": "2|yyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyy",
  "usuario": {
    "id": 2,
    "nombre_completo": "Estudiante Demo UNA Puno",
    "correo": "estudiante@est.unap.edu.pe",
    "rol": "Estudiante"
  }
}
```

#### `GET /api/me` y `POST /api/logout` (`auth:sanctum`)
- `GET /api/me` → `200`: `{ "estado": "OK", "usuario": { "id": 2, "nombre_completo": "...", "correo": "...", "rol": "Estudiante" } }`
- `POST /api/logout` → `200`: `{ "estado": "OK", "mensaje": "Sesión cerrada correctamente." }`

---

### 5.3 Gestión y Consulta del Menú Diario (`RF03`, `RF04`, `RNF01`)

- Turnos válidos: `Desayuno`, `Almuerzo`, `Cena`.
- `fecha` estricta: `AAAA-MM-DD` (zona horaria `America/Lima`).
- Nombre del plato: obligatorio, máximo `100` caracteres. Ingredientes: obligatorio.

#### `GET /api/menus/hoy` y `GET /api/menus?fecha=2026-12-12&turno=Almuerzo`
**Respuesta `200 OK`:**
```json
{
  "estado": "OK",
  "fecha": "2026-12-12",
  "total": 1,
  "menus": [
    {
      "id": 2,
      "fecha": "2026-12-12",
      "turno": "Almuerzo",
      "publicado_por": {
        "id": 1,
        "nombre": "Encargado Comedor UNA Puno",
        "rol": "Encargado"
      },
      "platos": [
        {
          "id": 2,
          "nombre": "Sopa de quinua",
          "descripcion": "Entrada caliente altoandina.",
          "ingredientes": "Quinua blanca, papa amarilla, zanahoria, apio"
        }
      ]
    }
  ]
}
```

#### `POST /api/menus` (`auth:sanctum` + `role:Encargado`)
Soporta **ambos** formatos:
- **Formato estructurado (múltiples platos):**
```json
{
  "fecha": "2026-12-13",
  "turno": "Almuerzo",
  "platos": [
    {
      "nombre": "Sopa de quinua",
      "descripcion": "Entrada caliente",
      "ingredientes": "Quinua, papa, zanahoria"
    },
    {
      "nombre": "Trucha frita con arroz",
      "ingredientes": "Trucha, arroz blanco, papa hervida, ensalada"
    }
  ]
}
```
- **Formato simple compatible con prototipo de Julissa:**
```json
{
  "fecha": "2026-12-13",
  "turno": "Cena",
  "plato_principal": "Pollo al horno con puré de papa",
  "ingredientes": "Pollo, papa amarilla, leche, ensalada"
}
```
- Si ya existe un menú para esa `(fecha, turno)` responde **`409 Conflict`** con `menu_id` para editar con `PUT /api/menus/{id}`.

#### `PUT /api/menus/{id}` y `DELETE /api/menus/{id}` (`auth:sanctum` + `role:Encargado`)
- `PUT /api/menus/{id}` recibe el mismo cuerpo que `POST /api/menus`, reemplaza los platos y responde `200 OK`.
- `DELETE /api/menus/{id}` elimina el menú y sus platos en cascada y responde `200 OK`.

---

### 5.4 Geolocalización del Campus UNA Puno (`RF05`, `RF06`, `RNF03`)

#### `GET /api/zonas-campus`
**Respuesta `200 OK`:**
```json
{
  "estado": "OK",
  "zona": {
    "id": 1,
    "nombre": "Ciudad Universitaria UNA Puno",
    "poligono": [
      { "lat": -15.8265, "lng": -70.0200 },
      { "lat": -15.8265, "lng": -70.0135 },
      { "lat": -15.8215, "lng": -70.0135 },
      { "lat": -15.8215, "lng": -70.0200 }
    ],
    "margen_error_m": 15,
    "activa": true
  },
  "zonas": [ ... ]
}
```

#### `POST /api/zonas-campus/validar`
**Request:**
```json
{
  "latitud": -15.8240,
  "longitud": -70.0168
}
```
**Respuesta `200 OK`:**
```json
{
  "estado": "OK",
  "zona": "Ciudad Universitaria UNA Puno",
  "dentro_campus": true,
  "distancia_borde_m": 0,
  "margen_error_m": 15,
  "mensaje": "Ubicación verificada dentro de Ciudad Universitaria UNA Puno."
}
```

---

### 5.5 Escáner Nutricional IA (`POST /api/escaneos`) — Modo Autenticado e Invitado

1. **Con `Authorization: Bearer <token>`:**
   - Sin límite de escaneos por hora.
   - Si envía `latitud` y `longitud` opcionales, se registran en el análisis.
   - Guarda automáticamente el análisis y los `alimentos` en BD y retorna `analisis_id` junto a `reporte`.
2. **Sin token (Modo Invitado):**
   - Límite de **3 escaneos por 60 minutos** identificado por `X-Device-Id` (con respaldo por IP si no se envía `X-Device-Id`). Al superar el límite retorna `429`.
   - Si se envía `"modo_invitado": true`, **exige** `latitud` y `longitud` (`422` si faltan) y valida que el punto esté dentro de `zonas_campus` (`403` si está fuera).
   - No guarda registros en `analisis_nutricionales`.

**Ejemplo Request (`application/json` o `multipart/form-data` con `foto`):**
```json
{
  "archivo": "almuerzo_unap.jpg",
  "tamano_kb": 2400,
  "latitud": -15.8240,
  "longitud": -70.0168,
  "modo_invitado": false,
  "porciones": {
    "trucha_frita": 150,
    "arroz_blanco": 100,
    "papa_hervida": 130
  }
}
```
También acepta `"imagen_base64"` (Base64 o Data URI `data:image/jpeg;base64,...`) desde Flutter.

**Respuesta `200 OK` (autenticado):**
```json
{
  "estado": "OK",
  "mensaje": "Analisis nutricional con IA completado correctamente.",
  "analisis_id": 12,
  "reporte": {
    "estado": "OK",
    "mensaje": "Analisis nutricional completado correctamente",
    "archivo": "almuerzo_unap.jpg",
    "tamano_kb": 2400,
    "proveedor": "motor-vision-unap",
    "confianza": 0.95,
    "calorias_kcal": 528.1,
    "proteinas_g": 36.7,
    "carbohidratos_g": 54,
    "alimentos": [
      {
        "nombre": "trucha_frita",
        "porcion_g": 150,
        "calorias_kcal": 285,
        "proteinas_g": 31.5,
        "carbohidratos_g": 0
      }
    ],
    "evaluacion_nutricional": {
      "nivel_calorico": "ADECUADO",
      "alertas": [],
      "recomendacion": "Plato equilibrado para un almuerzo universitario."
    }
  }
}
```

---

### 5.6 Historial Nutricional (`RF10`, `auth:sanctum`, Anti-IDOR)

- **`GET /api/historial?limite=50`**: devuelve los análisis del usuario autenticado ordenados del más reciente al más antiguo (máximo `100` por consulta).
- **`GET /api/historial/{id}`**: devuelve el detalle completo de un análisis propio; responde **`404`** si no existe o pertenece a otro usuario.
- **`DELETE /api/historial/{id}`**: elimina un análisis propio y sus alimentos detectados en cascada; responde **`404`** si pertenece a otro usuario.
