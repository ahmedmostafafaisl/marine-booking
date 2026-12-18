# Arabic and English content

Categories, activities, booking options, activity options, requirements and features can be written in **Arabic, English, or both**.

## The rule

- The English field keeps its name (`title`, `name`, `description`, `text`, `label`). Nothing existing was changed.
- Its Arabic twin is the same name plus `_ar` (`title_ar`, `name_ar`, `description_ar`, `text_ar`, `label_ar`). All of them are **nullable**.
- A **title / name / text / label needs at least one of the two languages**; a description may be left out in both.
- A new database column is `NULL` for every existing row. An English column that is NOT NULL in the schema holds `''` when a row was written in Arabic only (the English columns were not altered).

| Entity | English | Arabic (new) | One of the two required |
|---|---|---|---|
| Category | `name`, `description` | `name_ar`, `description_ar` | `name` |
| Activity | `title`, `description` | `title_ar`, `description_ar` | `title` |
| Booking option | `name`, `description` | `name_ar`, `description_ar` | `name` |
| Activity option | `name`, `description` | `name_ar`, `description_ar` | `name` |
| Requirement | `text` | `text_ar` | `text` |
| Feature definition | `label`, `options` | `label_ar`, `options_ar` | `label`; and for select / multi-select, `options` or `options_ar` |
| Feature value (text type) | `features.{key}` | `features_ar.{key}` | only if the feature is required: either one |

## Provider API

Works the same on `POST/PUT /provider/activities` (including the nested `options`, `requirements`, `booking_options`), `PUT /provider/activities/{activity}/options|requirements|features`, and `POST/PUT /provider/activities/{activity}/booking-options`.

- **Create / a list sent whole:** each item needs `name` or `name_ar` (`text` or `text_ar` for a requirement). Neither = `422` on both fields.
- **Partial update** (a field not sent is left alone): sending only `title_ar` adds Arabic and keeps the English. The activity must still end up with a title in one language: removing both = `422`.
- **Features:** `features_ar` is an object of Arabic values by feature key, for text-type features only. If it is not sent, the stored Arabic value is untouched (an older client never wipes it).
- **Responses** keep every existing key and add the Arabic ones next to them (`title_ar`, `description_ar`, `category.name_ar`, `options[].name_ar`, `requirements[].text_ar`, `booking_options[].name_ar`, `features[].label_ar`, `features[].value_ar`, and in lists `title_ar`/`category_ar`). The English key is **raw**, so an Arabic-only entry has `""` there.

## Customer app

Language-specific: the app sends `Accept-Language: ar|en` and gets one value per field (`title`, `category.name`, `description`, `safety_instructions`, price options, home/search categories). If that language is empty the other one is used, so a field is never blank when either language exists. The `q` search matches both languages.

## Website and dashboard

Every page shows the field in the current language (public `locale:public`, dashboard `admin_locale`), with the same fallback. Every form has an English and an Arabic input; edit forms show the **stored** value of each language (never the fallback), so saving cannot copy one language into the other. Feature lists are two textareas, `key|Label` per line; the Arabic line is matched to the English one by `key`; with only an Arabic list the keys come from it.

## Slugs

An English title/name gives the same slug as before. An Arabic-only one gets a slug from the Arabic text when it can be transliterated by `Str::slug`, otherwise from `activity` / `category` / `option` (unique suffix as before). Existing slugs never change; renaming only the Arabic text does not change the slug.

## Seeders

`php artisan db:seed` (and the bulk seeders) write the Arabic next to the English: categories, feature labels and option lists, activity titles and descriptions, activity options, requirements, booking options and the text feature values. The Arabic lives in one place, `database/seeders/Concerns/ArabicCatalog.php`; a text with no entry there is simply left without Arabic.

- The English data and the random numbers the bulk seeders draw are unchanged (compared before and after: the same rows, the same values).
- **Running the seeders again on an existing database fills in the Arabic that is still empty.** It never overwrites Arabic that is already there, so a name an admin edited in the dashboard stays.
- For the bulk activities, the Arabic title and description are written only when the row is created; rows created before the columns existed get Arabic for their categories, options, requirements, booking options, feature labels, option lists and text values, but not for their titles and descriptions (those were generated from random picks that cannot be replayed). `php artisan migrate:fresh --seed` gives everything.

## Not included (ask if you want them)

`location`, `meeting_point`, inclusions/exclusions text and the activity's city are not in the list you gave, so they are unchanged (cities already have `name_en` / `name_ar`).

## Inclusions / exclusions, and Arabic as the default language

- `activity_inclusions.description_ar` (new, nullable). Provider app (`inclusions[].description` / `description_ar`, either or both required), dashboard (Activity > Inclusions has an English and an Arabic input per row), resources (`description_ar`), customer app (`included` / `not_included` are returned in the request language, falling back to the other one), website.
- Multi-select feature values on the website are shown with their translated option labels (not the raw keys such as `bcd`).
- The website and the dashboard now open in **Arabic** until the visitor picks a language (`WEB_DEFAULT_LOCALE`, default `ar`; set `en` to go back). The mobile APIs are unchanged: they follow `Accept-Language`.
- Existing rows only get Arabic when it is stored: run `php artisan migrate` then `php artisan db:seed` (the seeders back-fill empty Arabic columns, never overwrite) or edit them in the dashboard.
