<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## CV Automation Pipeline

This project is a CV automation tool that transforms raw client CVs into professional, templated documents using AI-powered paraphrasing.

### Overview

The system follows this pipeline:

```
Raw CV (DOCX/PDF) → CvExtractor → CvParaphraser → Placeholder Replacement → Base Template → PDF Export
```

### Quick Start

#### 1. Configure a Profile

Add a profile to `config/cv.php`:

```php
'profiles' => [
    'surayya' => [
        'source' => storage_path('app/templates/surayya_source.docx'),
        'output_dir' => storage_path('app/output/surayya'),
    ],
],
```

#### 2. Place Files

- **Base Template**: Place your master template at `resources/cv/template CV.docx` (or update `config/cv.php`)
- **Source CV**: Place the raw client CV at the path specified in the profile's `source` key

#### 3. Generate CV

**Via HTTP Route:**
```
GET /cv/generate/{profileKey}?pdf=true&download=false
```

**Via CLI Command:**
```bash
php artisan cv:generate surayya
php artisan cv:generate surayya --no-pdf  # Skip PDF, only DOCX
php artisan cv:generate --list  # List available profiles
```

### Adding a New Profile

1. Place the raw client CV file in `storage/app/templates/` (or your preferred location)
2. Add the profile to `config/cv.php`:
   ```php
   'profiles' => [
       'client_name' => [
           'source' => storage_path('app/templates/client_source.docx'),
           'output_dir' => storage_path('app/output/client_name'),
       ],
   ],
   ```
3. Run the generator:
   ```bash
   php artisan cv:generate client_name
   ```

### Template Placeholders

The base template should use these placeholders:

- **Basic Info**: `{NAME}`, `{TITLE}`, `{ADDRESS}`, `{PHONE}`, `{EMAIL}`, `{LINKEDIN}`, `{WEBSITE}`, `{NATIONALITY}`, `{VISA}`
- **Summary**: `{SUMMARY}`
- **Experience**: `{EXPERIENCE_1_TITLE}`, `{EXPERIENCE_1_COMPANY}`, `{EXPERIENCE_1_DATES}`, `{EXPERIENCE_1_LOCATION}`, `{EXPERIENCE_1_BULLETS}`
- **Education**: `{EDUCATION_1_DEGREE}`, `{EDUCATION_1_INSTITUTION}`, `{EDUCATION_1_DATES}`
- **Skills**: `{SKILLS}`
- **Languages**: `{LANGUAGES}`
- **Certificates**: `{CERTIFICATES}`

### Configuration

Key configuration files:

- `config/cv.php` - Template paths, profiles, paraphrasing settings
- `config/services.php` - AI API keys (RapidAPI for paraphrasing)

### Services

- **CvExtractor**: Extracts structured data from raw CV files
- **CvParaphraser**: Paraphrases CV sections using AI
- **CvPlaceholderReplacer**: Replaces placeholders in templates
- **CvPdfExporter**: Converts DOCX to PDF
- **CvGenerator**: Orchestrates the complete pipeline

### Output

Generated files are saved to the profile's `output_dir`:
- `{Name}.docx` - Filled template
- `{Name}.pdf` - PDF export (if enabled)

### API Endpoints

- `GET /cv/generate/{profileKey}` - Generate CV (returns JSON with file paths)
- `GET /cv/generate/{profileKey}?download=true` - Download generated PDF
- `GET /cv/profiles` - List available profiles

---

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
