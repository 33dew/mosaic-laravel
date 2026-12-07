# @mosaickit/laravel

## 1.1.0

### Minor Changes

- 7b7873a: Add the `Money` field: amounts are stored and returned in minor units, the schema carries the currency and decimal places, CSV exports write major units, and the panel shows and edits amounts in the user's currency format. On narrow screens the panel moves the top bar settings and account links into the navigation drawer, and the Polish create label is now "Dodaj".

## 1.0.0

### Major Changes

- 4e010c0: First stable release: declarative resources with a REST API, validation and Policies, schema and OpenAPI 3.1, a typed client with TanStack Query hooks, and the React admin panel on Tessera with Inertia and SPA modes.
