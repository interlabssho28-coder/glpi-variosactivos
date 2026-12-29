# glpi-variosactivos

Plugin para **GLPI 11.0.x** (PHP 8.2+) que añade a los formularios nativos el tipo de pregunta **Varios activos** (selección múltiple), con soporte opcional de **filtro por subtipo de activo** (por ejemplo *Escritorio*, *Laptop*, *Servidor*) y vinculación automática de todos los activos elegidos a la pestaña **Elementos** del Cambio, Ticket o Problema creado.

![Vista previa del plugin glpi-variosactivos](docs/preview-variosactivos.svg)

---

## ¿Qué problema resuelve?

En los formularios nativos de GLPI 11, el tipo de pregunta **Elemento** solo permite seleccionar **un único activo** por pregunta. En escenarios reales (ventanas de mantenimiento, bajas/exclusiones por lote, parches de servidores o reemplazo de switches), obligar al usuario a abrir un formulario por cada equipo o escribir los nombres a mano rompe la trazabilidad con el inventario.

Con **`variosactivos`**:
- El usuario elige **uno o varios activos** en un mismo campo desplegable con búsqueda (`Select2` múltiple).
- Al enviar el formulario, el plugin vincula automáticamente cada activo seleccionado al **Cambio, Ticket o Problema** destino en su pestaña **Elementos**, y los muestra en texto legible dentro de las respuestas.
- No crea tablas adicionales ni modifica datos existentes de GLPI.

---

## Funcionalidades

- **Selección múltiple de activos** en cualquier formulario nativo de GLPI 11 (categoría *Elemento* → *Varios activos*).
- **Soporte para todos los tipos de activos**: Computadoras, Dispositivos de red, Impresoras, Monitores, Periféricos, Teléfonos, Software, Racks, PDUs, Líneas y **tipos de activos personalizados** de GLPI 11 (por ejemplo `UPS`).
- **Visualización enriquecida**: muestra el subtipo del activo (p. ej. *Servidor*, *Laptop*, *Switch*) junto al nombre en el desplegable.
- **Filtro opcional por subtipo (`types_ids` / `types_exclude`)**: permite limitar una pregunta a ciertos subtipos (p. ej. solo *Servidores*) o excluirlos (p. ej. *Otros tipos*) mediante `extra_data`, conservando la configuración al editar el formulario.
- **Vinculación automática a destinos ITIL**: funciona automáticamente para cualquier destino **Cambio**, **Ticket** o **Problema**, ignorando duplicados de forma segura.
- **Condiciones nativas**: soporta reglas de visibilidad condicional y validación *Está vacío / No está vacío* (campos obligatorios).

---

## Seguridad y rendimiento

Este plugin fue revisado específicamente para entornos productivos multi-entidad:

### Seguridad
- **Aislamiento de entidades (anti-IDOR)**: en `prepareEndUserAnswer()`, todos los IDs enviados por el usuario se validan en el servidor contra `getEntitiesRestrictCriteria()`, impidiendo vincular activos pertenecientes a otras entidades mediante peticiones manipuladas.
- **Exclusión de papelera y plantillas**: valida `is_deleted = 0` e `is_template = 0` antes de aceptar cualquier activo.
- **Lista blanca estricta de tipos de activo**: tanto `QuestionTypeVariosActivos` como `hook.php` restringen `itemtype` a `getAllowedItemtypes()` (nunca acepta clases arbitrarias de `CommonDBTM`).
- **SQL parametrizado y Twig seguro**: todas las consultas utilizan el *query builder* de GLPI (`$DB->request()`), con `declare(strict_types=1)` y escape automático en plantillas Twig.
- **Compatible con PHP 8.2, 8.3 y 8.4**: sin funciones deprecadas ni límite máximo de versión de PHP (`'min' => '8.2'`), permitiendo ejecutarlo sobre las versiones más recientes y parcheadas de PHP.

### Rendimiento
- **Sin consultas N+1**: tanto la validación de IDs (`prepareEndUserAnswer`) como el formateo de nombres legibles (`formatRawAnswer`) ejecutan **1 sola consulta en lote (`WHERE id IN (...)`) por tipo de activo**, incluso si el usuario selecciona decenas de equipos.
- **Cero tablas extra**: utiliza el almacenamiento nativo de respuestas JSON de formularios de GLPI 11.

---

## Requisitos

- **GLPI**: `11.0.0` – `12.0.x`
- **PHP**: `>= 8.2` (compatible con PHP 8.2.37+, 8.3.38+ y 8.4.29+)

---

## Instalación

> **Importante:** la carpeta dentro de `plugins/` debe llamarse exactamente **`variosactivos`** para que GLPI cargue el namespace `GlpiPlugin\Variosactivos`.

### Opción A — Clonar con Git (recomendado)

```bash
cd /var/www/html/glpi/plugins
git clone https://github.com/interlabssho28-coder/glpi-variosactivos.git variosactivos
chown -R www-data:www-data variosactivos
```

### Opción B — Instalación manual (ZIP)

1. Descarga el repositorio como ZIP desde GitHub (**Code → Download ZIP**).
2. Descomprime el contenido dentro de `/var/www/html/glpi/plugins/variosactivos` (verificando que `setup.php`, `hook.php` y `src/` queden directamente dentro de esa carpeta).
3. Ajusta permisos al usuario del servidor web:

```bash
chown -R www-data:www-data /var/www/html/glpi/plugins/variosactivos
```

### Activación en GLPI

Desde **Configuración → Plugins** (*Varios activos en formularios*) o mediante CLI:

```bash
cd /var/www/html/glpi
php bin/console plugin:install variosactivos
php bin/console plugin:activate variosactivos
php bin/console cache:clear
```

---

## Uso en formularios

1. Ve a **Administración → Formularios** (o **Asistencia → Formularios**), abre o crea un formulario y haz clic en **Añadir pregunta**.
2. Selecciona categoría **Elemento** → **Varios activos**.
3. Elige el tipo de activo (por ejemplo *Computadora*, *Dispositivo de red*, *Impresora* o un tipo personalizado).
4. Marca **Obligatorio** si el usuario debe elegir al menos un equipo y guarda.
5. No hace falta configurar nada extra en el destino: cualquier **Cambio**, **Ticket** o **Problema** generado por el formulario recibirá automáticamente los activos en su pestaña **Elementos**.

### Filtro opcional por subtipo (`extra_data`)

Si deseas separar un tipo de activo por subtipo (por ejemplo, una pregunta solo para *Servidores* y otra para *Laptops*), la configuración JSON (`extra_data`) de la pregunta admite:

```json
{
  "itemtype": "Computer",
  "types_ids": [3],
  "types_exclude": 0
}
```

- `types_ids`: lista de IDs del desplegable de subtipo correspondiente (ej. `glpi_computertypes.id`).
- `types_exclude`: `0` para incluir solo esos subtipos, o `1` para mostrar todos los activos **excepto** esos subtipos (útil para listas *"Otro tipo"*).

---

## Estructura del plugin

```text
variosactivos/
├── setup.php                        # Registro del plugin, tipo de pregunta y hook ITEM_ADD
├── hook.php                         # Vinculación automática de activos al Cambio/Ticket/Problema
├── src/
│   ├── QuestionTypeVariosActivos.php # Renderizado Twig, validación anti-IDOR y formateo en lote
│   └── VariosActivosConfig.php       # Serialización/deserialización JSON de extra_data
└── docs/
    └── preview-variosactivos.svg     # Vista previa de interfaz
```

---

## Licencia

Distribuido bajo licencia **GPLv2+**. Consulta [LICENSE](LICENSE) para más detalles.

---

Desarrollado por **Luís Berrio** · [Portafolio](https://interlabssho28-coder.github.io/#desarrollos)
