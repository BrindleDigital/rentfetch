# Changes

## 0.39.17

* Mark Rent Manager unit amenities as a synced field in the unit editor for use with Rent Fetch Sync 0.16.16 and Rent Fetch API 0.4.17.
* Keep unit features containing ampersands and apostrophes together in the desktop and mobile floor plan lists.

## 0.39.16

* Allow manually authored, published child Pages under `/floorplans/` to load instead of returning a 404. An exact matching published Page takes priority over a single floor plan; draft, private, and trashed Pages leave floor plan routing unchanged.
* Preserve deeper child Pages and native Page Break pagination under the floor plan URL base, including sites with a permalink prefix.

## 0.39.15

* Remove saving of the retired Yardi Voyager-code conversion setting.

* Scope property, floor plan and unit relationships, availability queries and monitoring by provider. Preserve manual attachments, using a specific floor plan selection when external identifiers overlap.

* Add RentEGI property-code settings, source labels, and synchronized-field definitions while keeping fields absent from its feed editable.
* Export saved property, floor plan and unit endpoint error details for all supported integrations, with credential redaction and existing Yardi recovery handling.
* Clear registered frontend caches through WordPress APIs, including persistent object caches, and return no floor plans when a requested property is absent from the aggregate.

## 0.39.14

* Added property-wide Yardi floor-plan API failure details to monitoring, including the specific API, endpoint, error, affected plans, and timezone-aware timestamps, while suppressing older errors after a successful full refresh.

## 0.39.13

* Fixed office-hours displays dropping minutes from manually entered and synced times in property shortcodes and sidebar dropdowns, while preserving compact whole-hour formatting.

## 0.39.12

* Added an enabled-by-default setting and editable label for the single floor plan Available Units button, preserving its visibility on existing sites after updates.
* Added a downward arrow to the button and clarified floor plan button settings to distinguish the unit-list jump from leasing, contact, and tour links.
* Clarified default availability-link and no-availability-link labels without replacing saved site labels.

## 0.39.11

* Fixed tour play icon sizing and alignment by using a fixed 16px icon size instead of the medium text-size token, so site typography changes do not resize the icon.

## 0.39.10

* Added frontend image alt text that prioritizes image-specific API descriptions and captions, with property, floor plan, or apartment names as fallbacks.
* Preserved image descriptions in unit galleries that use floor plan photos and in enlarged lightbox images and thumbnails.
* Used individual Rent Manager image descriptions and captions instead of image-category descriptions, and added Entrata caption fallbacks.
* Fixed text wrapping, spacing, and status-dot alignment in the Rent Fetch admin bar dropdown.
