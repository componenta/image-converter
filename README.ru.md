# Componenta Image Converter

[English](README.md)

Преобразование статических растровых изображений в выбранный формат. Для повторного сжатия без смены формата используйте [Image Compressor](https://github.com/componenta/image-compressor).

## Установка

```sh
composer require componenta/image-converter componenta/gd-image-processor
```

Требования: PHP 8.4 или новее в пределах ветки 8.x. Расширения `gd` и `exif` нужны только при установке реализации GD. Зависимости: Componenta Config 4, [Componenta File Reader 1](https://github.com/componenta/file-reader), [Componenta Stream Reader 1](https://github.com/componenta/stream-reader) и MIME Type Detector 3.

Документация для версии 2.x. [Переход с предыдущей версии](UPGRADE.md).

Пространство имён: `Componenta\Image\Converter`.

Встроенные кодеки GD используют [componenta/gd-image-processor](https://github.com/componenta/gd-image-processor), который устанавливается явно для встроенных обработчиков. Для собственных обработчиков достаточно `componenta/image-converter`. Без реализации GD фабрика не регистрирует встроенные обработчики, а их прямой вызов завершается исключением преобразования. Независимый контракт обработки предоставляет [componenta/image-processing](https://github.com/componenta/image-processing).

## Быстрый старт

```php
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\ImageConversionOptions;

$converter = ImageConverter::createDefault();

$image = $converter->convertFile(
    'photo.png',
    'webp',
    new ImageConversionOptions(quality: 85),
);

file_put_contents('photo.webp', $image->content);
```

`convertFile()` принимает путь к локальному файлу; `convert()` — байты изображения или поток PSR-7. Оркестратор определяет MIME-тип по содержимому и выбирает зарегистрированный обработчик.

## Поддерживаемые форматы

| Целевой формат | Исходные форматы | Класс | По умолчанию |
| --- | --- | --- | --- |
| JPEG | PNG, WebP, AVIF, BMP | `GdJpegConverter` | `quality: 82` |
| PNG | JPEG, WebP, AVIF, BMP | `GdPngConverter` | `compressionLevel: 6` |
| WebP | JPEG, PNG, AVIF, BMP | `GdWebPConverter` | `quality: 80` |
| AVIF | JPEG, PNG, WebP, BMP | `GdAvifConverter` | `quality: 80` |

Целевой формат задаётся MIME-типом, коротким именем или зарегистрированным расширением: `image/jpeg`, `jpeg`, `jpg`, `.jpg`. Регистр букв не учитывается. Преобразование в тот же формат встроенными обработчиками не поддерживается.

## Публичный API

### [`ImageConverter`](src/ImageConverter.php)

Выбирает зарегистрированный конвертер по целевому формату.

#### `__construct()`

`__construct(iterable $converters = [], MimeTypeDetectorInterface $detector = new FinfoDetector(), ImageProcessingLimits $limits = new ImageProcessingLimits())`

Создаёт сервис с указанными обработчиками.

| Аргумент | Описание |
| --- | --- |
| `$converters` | Набор обработчиков, реализующих оба контракта конвертера. По умолчанию пустой. |
| `$detector` | Определяет MIME-тип исходного изображения. По умолчанию `FinfoDetector`. |
| `$limits` | Ограничения входного и выходного размера; по умолчанию стандартные. |

**Исключения:** `ConversionConfigurationException`.

#### `createDefault()`

`createDefault(MimeTypeDetectorInterface $detector = new FinfoDetector(), ImageProcessingLimits $limits = new ImageProcessingLimits()): self`

Статическая фабрика создаёт экземпляр со всеми встроенными обработчиками, доступными в установленной сборке GD. Обычный конструктор по умолчанию создаёт пустой реестр.

| Аргумент | Описание |
| --- | --- |
| `$detector` | Детектор MIME-типа; по умолчанию `FinfoDetector`. |
| `$limits` | Ограничения для оркестратора и всех созданных обработчиков. |

**Возвращает:** `ImageConverter`.

**Исключения:** `ConversionConfigurationException`.

#### `convert()`

`convert(string|StreamInterface $source, string $targetType, ?ImageConversionOptions $options = null): ConvertedImage`

Преобразует изображение в указанный формат.

| Аргумент | Описание |
| --- | --- |
| `$source` | Байты изображения или поток PSR-7. Не путь к файлу. |
| `$targetType` | Целевой MIME-тип, короткое имя или расширение, например `webp`, `image/webp`, `.webp`. |
| `$options` | Настройки операции. `null` — настройки обработчика по умолчанию. |

**Возвращает:** `ConvertedImage` — байты и метаданные результата.

**Исключения:** `ConversionExceptionInterface`, `ConversionStreamExceptionInterface`.

#### `convertFile()`

`convertFile(string $path, string $targetType, ?ImageConversionOptions $options = null): ConvertedImage`

Преобразует изображение из локального файла, не изменяя его.

| Аргумент | Описание |
| --- | --- |
| `$path` | Путь к обычному локальному файлу. URL и обёртки потоков не поддерживаются. |
| `$targetType` | Целевой MIME-тип, короткое имя или расширение, например `webp`, `image/webp`, `.webp`. |
| `$options` | Настройки операции. `null` — настройки обработчика по умолчанию. |

**Возвращает:** `ConvertedImage` — байты и метаданные результата.

**Исключения:** `ConversionExceptionInterface`, `ConversionFileExceptionInterface`.

Чтение ограничено `maxInputBytes`. Символьные ссылки на обычные файлы разрешены. Проверка права доступа к пути — обязанность приложения.

#### `canConvertFormat()`

`canConvertFormat(string $sourceMimeType, string $targetType): bool`

Проверяет совместимость исходного MIME-типа с целевым форматом. Не читает изображение, не вызывает MIME-детектор и не выполняет обработку.

| Аргумент | Описание |
| --- | --- |
| `$sourceMimeType` | MIME-тип исходного изображения без параметров, например `image/jpeg`. Регистр букв не учитывается; известные псевдонимы поддерживаются обработчиками. |
| `$targetType` | Целевой MIME-тип, короткое имя или расширение, например `webp`, `image/webp`, `.webp`. |

**Возвращает:** `true`, если зарегистрирован подходящий обработчик и он поддерживает исходный формат; иначе `false`. Некорректный MIME-тип, шаблоны MIME и значения с параметрами возвращают `false`.

Метод учитывает доступность нужных кодеков при использовании встроенных обработчиков. Подходит для выбора формата без чтения изображения.

#### `canConvert()`

`canConvert(string|StreamInterface $source, string $targetType): bool`

Предварительно проверяет возможность преобразования в выбранный формат.

| Аргумент | Описание |
| --- | --- |
| `$source` | Байты изображения или поток PSR-7. Не путь к файлу. |
| `$targetType` | Целевой MIME-тип, короткое имя или расширение, например `webp`, `image/webp`, `.webp`. |

**Возвращает:** `true`, если определён MIME-тип источника и найден подходящий конвертер. `false` — если формат недоступен, чтение или определение типа не удалось, превышен входной лимит либо поток не поддерживает позиционирование.

**Исключения:** `ConversionStreamPositionRestoreExceptionInterface`.

Положительный результат не гарантирует успешную обработку. Не нужно вызывать этот метод перед каждой операцией: `convert()` проверяет источник самостоятельно.

#### `canConvertFile()`

`canConvertFile(string $path, string $targetType): bool`

Проверяет возможность преобразования изображения из локального файла. Не изменяет файл и не выполняет обработку.

| Аргумент | Описание |
| --- | --- |
| `$path` | Путь к обычному локальному файлу. URL и обёртки потоков не поддерживаются. |
| `$targetType` | Целевой формат изображения. |

**Возвращает:** `true`, если файл удалось прочитать в пределах `maxInputBytes`, определить MIME-тип и найти подходящий обработчик; иначе `false`. Отсутствующий или недоступный файл, недопустимый путь, обычные ошибки чтения, превышение входного лимита и неподдерживаемый формат возвращают `false`.

**Исключения:** `ConversionFileCloseException` при сбое закрытия собственного файлового дескриптора.

Символьные ссылки на обычные файлы допустимы. Проверка прав доступа к пути — обязанность приложения. Положительный результат не гарантирует успешную обработку: содержимое, размеры и параметры проверяются при выполнении операции.

#### `addConverter()`

`addConverter(ImageConverterInterface&ImageConversionTargetProviderInterface $converter): void`

Регистрирует обработчик целевого формата. Конфликт MIME-типа или псевдонима отклоняется без изменения реестра.

| Аргумент | Описание |
| --- | --- |
| `$converter` | Конвертер, реализующий `ImageConverterInterface` и `ImageConversionTargetProviderInterface`. |

**Исключения:** `ConversionConfigurationException`.

#### Свойства

| Свойство | Тип | Описание |
| --- | --- | --- |
| `targetMimeTypes` | `list<string>` | Уникальные зарегистрированные MIME-типы в порядке регистрации, без псевдонимов. Доступно только для чтения; пустой реестр возвращает `[]`. Не проверяет доступность кодировщиков GD. |

### Обработчики

Встроенные обработчики находятся в `Componenta\Image\Converter\Codec`. При известном целевом формате можно вызвать конвертер напрямую.

```php
use Componenta\Image\Converter\Codec\GdWebPConverter;

$codec = new GdWebPConverter(defaultQuality: 85);
$image = $codec->convert($source);
```

Здесь `$source` — байты изображения или поток PSR-7.

Аргументы конструкторов встроенных обработчиков:

| Аргумент | Тип | Описание |
| --- | --- | --- |
| `defaultQuality` | `int` | JPEG, WebP, AVIF: качество от 0 до 100. Значения по умолчанию указаны в таблице форматов. |
| `defaultCompressionLevel` | `int` | PNG: уровень сжатия от 0 до 9, по умолчанию 6. |
| `limits` | `ImageProcessingLimits` | Ограничения ресурсов; по умолчанию стандартные. |
| `processor` | `?ImageProcessorInterface` | Процессор, совместимый с настройками кодирования GD; по умолчанию установленная реализация GD. |

**Исключения:** `ConversionConfigurationException`.

### [`ImageConverterInterface`](src/ImageConverterInterface.php)

Контракт обработчика. Реализуйте его для добавления собственного формата или способа обработки.

#### `convert()`

`convert(string|StreamInterface $source, ?ImageConversionOptions $options = null): ConvertedImage`

Преобразует изображение в фиксированный целевой формат обработчика.

| Аргумент | Описание |
| --- | --- |
| `$source` | Байты изображения или поток PSR-7. Не путь к файлу. |
| `$options` | Настройки операции. `null` — настройки обработчика по умолчанию. |

**Возвращает:** `ConvertedImage` — байты и метаданные результата.

**Исключения:** `ConversionExceptionInterface`, `ConversionStreamExceptionInterface`.

#### `supports()`

`supports(string $mimeType): bool`

Проверяет поддержку известного исходного MIME-типа без чтения изображения. Встроенные обработчики также учитывают доступность нужных кодеков GD.

| Аргумент | Описание |
| --- | --- |
| `$mimeType` | Исходный MIME-тип, например `image/jpeg`. |

**Возвращает:** `true`, если формат поддерживается; иначе `false`.

Оркестратор вызывает этот метод самостоятельно. Он не проверяет содержимое файла или ограничения размеров.

### [`ImageConversionTargetProviderInterface`](src/ImageConversionTargetProviderInterface.php)

Обязательный дополнительный контракт для регистрации конвертера в оркестраторе.

| Свойство | Тип | Описание |
| --- | --- | --- |
| `targetMimeType` | `string` | Один постоянный целевой MIME-тип изображения без параметров, например `image/x-special`. |
| `targetAliases` | `list<string>` | Дополнительные короткие имена или расширения, например `['special']`. |

Канонический MIME-тип и его подтип доступны автоматически: `image/x-special` и `x-special`. Псевдоним `special` не регистрирует MIME-тип `image/special`. Результат должен соответствовать объявленному формату.

Собственный обработчик передаётся в конструктор или регистрируется через `addConverter()`. При вызове оркестратором он получает байты изображения и отвечает за корректность результата, параметры и ограничения обработки.

### [`ImageConversionOptions`](src/ImageConversionOptions.php)

Неизменяемые параметры операции.

| Параметр | Форматы | Тип / по умолчанию | Описание |
| --- | --- | --- | --- |
| `quality` | JPEG, WebP, AVIF | `?int` / `null` | Качество от 0 до 100. |
| `compressionLevel` | PNG | `?int` / `null` | Уровень сжатия от 0 до 9; не меняет качество кодирования PNG. |
| `avifSpeed` | AVIF | `?int` / `null` | Скорость от 0 до 10; меньше — медленнее, с упором на сжатие. |

`null` использует настройку обработчика; стандартную скорость AVIF выбирает GD. Недопустимые сочетания и значения отклоняются.

**Исключения:** `ConversionException`.

### [`ConvertedImage`](src/ConvertedImage.php)

Результат операции. Все свойства доступны только для чтения.

| Свойство | Тип | Описание |
| --- | --- | --- |
| `content` | `string` | Байты изображения. |
| `mimeType` | `string` | MIME-тип, например `image/webp`. |
| `extension` | `string` | Расширение без точки, например `webp`. |
| `size` | `int` | Размер в байтах. |

Создание собственного результата: `new ConvertedImage($content, $mimeType, $extension)`. Содержимое должно быть непустым; MIME-тип изображения — без параметров; расширение — корректным и соответствующим известному формату. MIME-тип и расширение приводятся к нижнему регистру. Проверка метаданных не подтверждает корректность байтов.

**Исключения:** `ConversionException`.

### [`ImageProcessingLimits`](https://github.com/componenta/image-processing/blob/main/src/ImageProcessingLimits.php)

Неизменяемые ограничения ресурсов. Все значения должны быть положительными.

| Параметр | Тип | По умолчанию | Описание |
| --- | --- | --- | --- |
| `maxInputBytes` | `int` | `33554432` | Максимальный входной размер (32 МиБ). |
| `maxPixels` | `int` | `16000000` | Максимальное количество пикселей. |
| `maxWidth` | `int` | `8192` | Максимальная ширина. |
| `maxHeight` | `int` | `8192` | Максимальная высота. |
| `maxOutputBytes` | `int` | `67108864` | Максимальный выходной размер (64 МиБ). |

Недопустимые значения лимитов приводят к `InvalidArgumentException`.

При ручной настройке передавайте один объект ограничений оркестратору и обработчикам:

```php
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Converter\ImageConverter;
use Componenta\Image\Converter\Codec\GdWebPConverter;

$limits = new ImageProcessingLimits(maxInputBytes: 8 * 1024 * 1024);
$converter = new ImageConverter(
    [new GdWebPConverter(limits: $limits)],
    limits: $limits,
);
```

Оркестратор ограничивает размер данных в байтах; обработчики также ограничивают геометрию изображения. Эти ограничения не гарантируют абсолютный предел памяти или времени. Для недоверенных загрузок необходимы дополнительные ограничения ресурсов и проверка входных данных.

## Работа с потоками

Поток с поддержкой позиционирования читается с начала, его исходная позиция восстанавливается и при успехе, и при ошибке. Поток без поддержки позиционирования читается однократно с текущей позиции; предварительная проверка его не читает.

## Исключения

Исключения находятся в `Componenta\Image\Converter\Exception`. Перехватывайте нужную категорию по интерфейсу.

| Интерфейс | Описание |
| --- | --- |
| `ConversionExceptionInterface` | Ошибки обработки, неподдерживаемые форматы и параметры, превышение лимитов, некорректная конфигурация. |
| `ConversionFileExceptionInterface` | Ошибки пути и файлового ввода-вывода. |
| `ConversionStreamExceptionInterface` | Ошибки чтения и позиционирования потока. |
| `ConversionStreamPositionRestoreExceptionInterface` | Не удалось восстановить позицию потока. Наследует интерфейс ошибок потока. |

| Конкретное исключение | Описание |
| --- | --- |
| `ConversionException` | Ошибка операции, параметров или результата. |
| `ConversionConfigurationException` | Некорректная конфигурация. Наследует `InvalidArgumentException`. |
| `ConversionFileUnavailableException` | Файл отсутствует или путь недоступен. |
| `ConversionInvalidFileException` | Недопустимый путь или тип файла. |
| `ConversionFileReadException` | Ошибка открытия, чтения или закрытия файла. |
| `ConversionFileCloseException` | Ошибка закрытия собственного файла; наследует `ConversionFileReadException`. |
| `ConversionStreamException` | Ошибка чтения потока. |
| `ConversionStreamPositionRestoreException` | Ошибка восстановления позиции потока. |

Превышение лимита размера файла — ошибка обработки, а не файлового ввода-вывода. Причина ошибки, если она сохранена, доступна через `getPrevious()`. При ошибке восстановления позиции потока или закрытия файла предшествующее исключение чтения доступно в `readFailure`.

```php
use Componenta\Image\Converter\Exception\ConversionExceptionInterface;
use Componenta\Image\Converter\Exception\ConversionFileExceptionInterface;

try {
    $image = $converter->convertFile('photo.png', 'webp');
} catch (ConversionFileExceptionInterface $error) {
    // Ошибка доступа к источнику.
} catch (ConversionExceptionInterface $error) {
    // Ошибка обработки изображения.
}
```

## Ограничения форматов

- Поддерживаются только статические изображения. GIF, APNG, анимированные WebP и последовательности AVIF не поддерживаются.
- Ориентация JPEG из EXIF применяется при обработке. При преобразовании в JPEG прозрачные области накладываются на белый фон.
- Сохранение метаданных, цветовых профилей, HDR и исходной глубины цвета не гарантируется. Дополнительные данные вне контейнера JPEG или WebP удаляются при перекодировании.
- 16-битные PNG с цветовым ключом прозрачности не поддерживаются; остальные преобразуются с уменьшенной точностью. Сохранение прозрачности 32-битного BMP не гарантируется.
- Значения прозрачности PNG могут измениться на единицу; низкое качество AVIF также влияет на точность прозрачности.
- AVIF с преобразованиями отображения основного изображения (поворот, отражение, кадрирование, изменение пропорций) отклоняется, если эти преобразования меняют изображение. AVIF с дорожками требует основной марки `avif`.

Для длительно работающих процессов используйте сборку GD с исправлением [утечки памяти при кодировании AVIF](https://github.com/libgd/libgd/pull/832), либо изолируйте кодирование AVIF в отдельных процессах.

## Интеграция с контейнером зависимостей

Поставщик конфигурации `Componenta\Image\Converter\ConfigProvider` регистрирует `ImageConverter` и четыре встроенных обработчика. Оркестратор использует доступные встроенные обработчики и сохраняет пользовательские замены. После загрузки конфигурации получите сервис из контейнера PSR-11:

```php
$converter = $container->get(ImageConverter::class);
```

Зарегистрируйте `ImageProcessingLimits::class` для настройки пределов стандартных фабрик и `MimeTypeDetectorInterface::class` для собственного детектора (по умолчанию `FinfoDetector`). Переопределённые обработчики сохраняют собственные настройки. Все пять вызываемых фабрик принимают `ContainerValue` из Config 4 согласно соглашению DI 6. При отсутствии привязки используются значения по умолчанию; существующая привязка проверяется по ожидаемому контракту. Недопустимая привязка (в том числе `null` или обработчик без контракта целевого формата) приводит к `Componenta\Config\Exception\InvalidContainerValueException`. Для самостоятельного `createDefault()` контейнер не требуется. По умолчанию `ImageConverterInterface` не связывается с конкретным кодеком. Используйте `ImageConverter` для выбора формата или явно укажите класс кодека.

## Лицензия

[MIT](LICENSE).

### Обработчик независимого процессора и геометрия

`Codec\ProcessorConverter::__construct(ImageProcessorInterface $processor, ImageProcessingOptions $processing, string $extension, array $targetAliases = [], ImageProcessingLimits $limits = new ImageProcessingLimits())` адаптирует произвольный процессор к реестру преобразования. Некорректное или несовместимое расширение результата отклоняется в конструкторе, до обработки источника. Передайте обработчик конструктору `ImageConverter` или зарегистрируйте через `addConverter()`. Настройки вызова принимают `encodingOptions: ImageEncodingOptionsInterface` и `geometry: ImageGeometryOptions`; целевой MIME-тип явных настроек должен совпадать с форматом обработчика. Универсальный обработчик не интерпретирует поля качества, уровня и скорости; их смысл определяет реализация процессора. Встроенные обработчики GD также принимают явные настройки кодирования и геометрию, поэтому обрезка, изменение размеров и преобразование выполняются за один проход декодирования и кодирования.

Явные параметры кодирования должны соответствовать запрошенному целевому формату. Несовпадение отклоняется до чтения потока или файла, в том числе при использовании стороннего обработчика.

Команды BMP RLE4/RLE8 проверяются по границам растра, палитры и данных. Для сохранения фоновых пикселей разреженного RLE BMP при выводе PNG используется RGB.

Индексированные BMP с заголовками Windows V4/V5 и данными RGB или RLE4/RLE8 поддерживаются через приведение проверенного заголовка к совместимому с GD виду; дополнительные метаданные и профили не сохраняются. RLE с отрицательной высотой и несжатые BMP с некорректными границами растра или индексами палитры отклоняются.
