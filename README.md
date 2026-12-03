# Laravel SIFEN Paraguay 🇵🇾

Paquete Laravel para generar, firmar y enviar documentos electrónicos (Factura, Autofactura, Nota de crédito, Nota de débito y Nota de remisión) y eventos al SIFEN de la DNIT (Paraguay). Usa [dazza-dev/sifen-py](https://github.com/dazza-dev/sifen-py).

## Instalar

Mientras los paquetes no tengan versión publicada, se instalan desde GitHub (`dev-main`). Agrega los repositorios al `composer.json` de tu proyecto:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/dazza-dev/sifen-xml-generator" },
    { "type": "vcs", "url": "https://github.com/dazza-dev/sifen-signer" },
    { "type": "vcs", "url": "https://github.com/dazza-dev/sifen-sender" },
    { "type": "vcs", "url": "https://github.com/dazza-dev/sifen-py" },
    { "type": "vcs", "url": "https://github.com/dazza-dev/sifen-kude" },
    { "type": "vcs", "url": "https://github.com/dazza-dev/laravel-sifen-py" }
]
```

```bash
composer require dazza-dev/laravel-sifen-py:dev-main
```

Requiere Laravel 11 o 12.

## Configurar

```bash
php artisan vendor:publish --tag="laravel-sifen-py-config"
```

## Migraciones

```bash
php artisan vendor:publish --tag="laravel-sifen-py-migrations"
php artisan migrate
```

| Tabla | Para qué |
|---|---|
| `sifen_certificates` | Ruta del `.p12`, contraseña (cifrada) y vencimiento. Polimórfica (`certificable`) |
| `sifen_cscs` | IdCSC, CSC (cifrado) y ambiente. Polimórfica (`cscable`) |
| `sifen_stamps` | Timbrado, inicio de vigencia, establecimiento, punto de expedición, tipo de DE y próximo número. Polimórfica (`stampable`) |
| `sifen_listings` | Catálogos del SIFEN |
| `sifen_documents` | CDC, número, estado, número de autorización, mensajes, URL del QR y ruta del XML |
| `sifen_batches` | Lotes enviados, su estado y las consultas hechas |
| `sifen_events` | Eventos enviados (cancelación, inutilización, conformidad...) |

## Insertar los catálogos

```bash
php artisan sifen-py:install
```

## Variables de entorno

```bash
SIFEN_TEST=true # true o false
SIFEN_CERTIFICATE_PATH=ruta_del_certificado.p12
SIFEN_CERTIFICATE_PASSWORD=clave_del_certificado
SIFEN_CSC_ID=0001 # en pruebas, si no se configura, se usa el CSC genérico de la Guía de Pruebas
SIFEN_CSC=ABCD0000000000000000000000000000
SIFEN_CERTIFICATE_DISK=local # disco de los .p12 de sifen_certificates (usar uno privado)
SIFEN_PATH=ruta_donde_se_guardaran_los_archivos
SIFEN_BATCH_CHECK_DELAY=600 # segundos entre consultas de un lote
SIFEN_BATCH_CHECK_ATTEMPTS=18 # consultas máximas por lote
SIFEN_EXPIRY_WATCH_MAIL=a@empresa.com,b@empresa.com # correos de los avisos diarios (sin correo no se programan)
SIFEN_EXPIRY_WATCH_AT=07:00 # hora del aviso
SIFEN_EXPIRY_WATCH_CERTIFICATE_DAYS=30 # avisar certificados que vencen en estos días
SIFEN_EXPIRY_WATCH_UNSENT_HOURS=48 # avisar documentos firmados y no enviados tras estas horas
SIFEN_EXPIRY_WATCH_REJECTED_DAYS=30 # avisar números rechazados en estos últimos días
```

## Ejemplos

### Enviar un documento

La estructura de datos está en [dazza-dev/sifen-xml-generator](https://github.com/dazza-dev/sifen-xml-generator).

```php
use DazzaDev\LaravelSifenPy\Facades\LaravelSifenPy;
use DazzaDev\LaravelSifenPy\Models\SifenDocument;
use DazzaDev\LaravelSifenPy\Models\SifenStamp;

$stamp = SifenStamp::where('document_type', 'invoice')->firstOrFail();

$client = LaravelSifenPy::getClient();
$client->setDocumentType('invoice');
$client->setDocumentData([
    ...$documentData,
    'stamp' => $stamp->toDocumentData(),
    'number' => $stamp->takeNumber(), // reserva el número con bloqueo, sin duplicados
]);

$result = $client->sendDocument();

$document = SifenDocument::fromResult('invoice', $result);
$document->documentable()->associate($invoice)->save();
```

### Enviar por lotes

```php
use DazzaDev\LaravelSifenPy\Models\SifenBatch;

$result = $client->sendBatch('invoice', $documents);

$batch = SifenBatch::fromResult('invoice', $result);
```

`SifenBatch::fromResult()` guarda el lote y sus documentos. Si SIFEN lo recibió, encola `CheckBatchJob`, que consulta el resultado cada `SIFEN_BATCH_CHECK_DELAY` segundos y actualiza el estado de cada documento (`approved`, `approved_with_observations`, `rejected`). El lote queda en `done`, `not_found` o, si se agotan las consultas, `unanswered`.

Necesita un worker de colas (`php artisan queue:work`).

### Eventos

```php
use DazzaDev\LaravelSifenPy\Models\SifenEvent;

$result = $client->sendEvent('cancellation', ['id' => 1, 'cdc' => $cdc, 'reason' => 'Error en el precio']);

SifenEvent::fromResult('cancellation', '1', $result, $cdc);
```

### Varios emisores

Con el trait `HasSifenPy` cada emisor (empresa, sucursal...) tiene sus certificados, CSC, timbrados, documentos, lotes y eventos, y un cliente propio:

```php
use DazzaDev\LaravelSifenPy\Traits\HasSifenPy;

class Company extends Model
{
    use HasSifenPy;
}

$client = $company->sifenClient(); // último certificado y CSC de la empresa; el CSC define el ambiente

$batch = SifenBatch::fromResult('invoice', $client->sendBatch('invoice', $documents), $company);
```

`CheckBatchJob` consulta cada lote con el cliente de su emisor, así funciona fuera de una request.

Para cambiar cómo se llama a SIFEN (un proxy, un transporte falso en tests), registra una implementación de `DazzaDev\SifenSender\Transport\Transport` en el contenedor; el cliente de la facade y el de cada emisor la usan en lugar de cURL:

```php
$this->app->instance(Transport::class, new MiTransporte);
```

### Avisos diarios

Con `SIFEN_EXPIRY_WATCH_MAIL` configurado, el paquete programa `ExpiryWatchJob` cada día a `SIFEN_EXPIRY_WATCH_AT` (necesita el scheduler: `php artisan schedule:work` o el cron de `schedule:run`). Manda un correo si hay:

- Certificados (el último de cada emisor) que vencen en los próximos 30 días.
- Documentos firmados (`generated`) sin enviar después de 48 horas; SIFEN los acepta hasta 72 horas después de firmados.
- Números rechazados en los últimos 30 días sin otro documento del mismo tipo y número: hay que reenviarlos corregidos o inutilizarlos.

```php
use DazzaDev\LaravelSifenPy\Jobs\ExpiryWatchJob;

(new ExpiryWatchJob)->warnings(); // los mismos avisos, sin mandar el correo
```

### Catálogos

```php
LaravelSifenPy::getListings();                // ['afectaciones-iva', 'ciudades', ...]
LaravelSifenPy::getListing('tipos-documento'); // [['code' => 1, 'name' => 'Factura electrónica'], ...]
```

Validar un código contra la tabla `sifen_listings`:

```php
use DazzaDev\LaravelSifenPy\Rules\ExistsInListings;

$request->validate([
    'currency' => ['required', new ExistsInListings('monedas')],
]);
```

## Tests

```bash
composer test
composer analyse
```

## Contribuciones

Contribuciones son bienvenidas. Si encuentras algún error o tienes ideas para mejoras, por favor abre un issue o envía un pull request. Asegúrate de seguir las guías de contribución.

## Autor

Laravel SIFEN Paraguay fue creado por [DAZZA](https://github.com/dazza-dev).

## Licencia

Este proyecto está licenciado bajo la [Licencia MIT](https://opensource.org/licenses/MIT).
