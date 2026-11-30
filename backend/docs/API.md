# API v1

Base URL: `{APP_URL}/api/v1` · JSON only · send `Accept: application/json` and `Accept-Language: ar|en`.

Signed-in endpoints need `Authorization: Bearer <access_token>`. Tokens are issued per app by `POST /auth/otp/verify` (or `POST /auth/social` with a Google/Apple ID token for the customer app and website; when it returns `needs_phone: true`, add a phone with `POST /me/phone` + `/me/phone/verify` before ordering) and only open that app's endpoints:
the mobile app signs in with `app: mobile`, a token that opens the customer, kitchen and driver endpoints (one app, three modes; the mode it opens in is `default_mode` on `POST /me`); the website uses `app: web` (customer and kitchen endpoints). Single-role scopes `customer|kitchen|driver` remain for older builds.

Errors: `422` with `{message, errors: {field: [..]}}` for validation and business rules (messages are translated), `401` expired token (call `/auth/refresh`), `403` wrong app or permission, `404` not yours or not found.

Real-time: Reverb (Pusher protocol). Authorise private channels at `POST /api/v1/broadcasting/auth` with the same Bearer token. Channels: `order.{id}` (status, driver location), `kitchen.{id}` (new orders and changes), `driver.{id}` (job offers), `ops` (admin). Events: `order.status`, `driver.location`, `delivery.offer`.

## Public catalogue

| Method | Path | Handler |
|---|---|---|
| `GET` | `/dishes/{id}` | CatalogueController@dish |
| `GET` | `/faqs` | CatalogueController@faqs |
| `GET` | `/home` | CatalogueController@home |
| `GET` | `/kitchens` | CatalogueController@kitchens |
| `GET` | `/kitchens/{slug}` | CatalogueController@kitchen |
| `GET` | `/kitchens/{slug}/reviews` | CatalogueController@kitchenReviews |
| `GET` | `/meta` | CatalogueController@meta |
| `GET` | `/pages/{slug}` | CatalogueController@page |
| `GET` | `/plans/{audience}` | BillingController@plans |
| `GET` | `/search` | CatalogueController@search |
| `GET` | `/sitemap` | CatalogueController@sitemap |

## Authentication

| Method | Path | Handler |
|---|---|---|
| `POST` | `/auth/logout` | AuthController@logout |
| `POST` | `/auth/otp/request` | AuthController@requestOtp |
| `POST` | `/auth/otp/verify` | AuthController@verifyOtp |
| `POST` | `/auth/refresh` | AuthController@refresh |
| `POST` | `/auth/social` | AuthController@social |

## Account (any signed-in user)

| Method | Path | Handler |
|---|---|---|
| `GET` | `/me` | AccountController@show |
| `POST` | `/me` | AccountController@update |
| `DELETE` | `/me` | AccountController@destroy |
| `GET` | `/me/devices` | AccountController@devices |
| `DELETE` | `/me/devices/{deviceId}` | AccountController@revokeDevice |
| `POST` | `/me/phone` | AccountController@requestPhone |
| `POST` | `/me/phone/verify` | AccountController@verifyPhone |
| `PUT` | `/me/push-token` | AccountController@updatePushToken |
| `GET` | `/meta` | CatalogueController@meta |

## Customer app & website

| Method | Path | Handler |
|---|---|---|
| `GET` | `/addresses` | Customer\AddressController@index |
| `POST` | `/addresses` | Customer\AddressController@store |
| `PUT|PATCH` | `/addresses/{id}` | Customer\AddressController@update |
| `DELETE` | `/addresses/{id}` | Customer\AddressController@destroy |
| `POST` | `/addresses/{id}` | Customer\AddressController@update |
| `GET` | `/favorites` | Customer\FavoriteController@index |
| `POST` | `/favorites/toggle` | Customer\FavoriteController@toggle |
| `GET` | `/orders` | Customer\OrderController@index |
| `POST` | `/orders` | Customer\OrderController@store |
| `POST` | `/orders/quote` | Customer\OrderController@quote |
| `GET` | `/orders/{order}` | Customer\OrderController@show |
| `POST` | `/orders/{order}/cancel` | Customer\OrderController@cancel |
| `POST` | `/orders/{order}/payment/check` | Customer\OrderController@checkPayment |
| `GET` | `/orders/{order}/reorder` | Customer\OrderController@reorder |
| `POST` | `/orders/{order}/reviews` | Customer\ReviewController@store |
| `GET` | `/tickets` | Customer\SupportController@index |
| `POST` | `/tickets` | Customer\SupportController@store |
| `GET` | `/tickets/{ticket}` | Customer\SupportController@show |
| `POST` | `/tickets/{ticket}/messages` | Customer\SupportController@reply |
| `GET` | `/wallet` | Customer\WalletController@show |

## Kitchen app & dashboard

| Method | Path | Handler |
|---|---|---|
| `GET` | `/kitchen` | Kitchen\StoreController@show |
| `POST` | `/kitchen` | Kitchen\StoreController@store |
| `GET` | `/kitchen/dishes` | Kitchen\MenuController@dishes |
| `POST` | `/kitchen/dishes` | Kitchen\MenuController@storeDish |
| `PUT` | `/kitchen/dishes/{id}` | Kitchen\MenuController@updateDish |
| `PATCH` | `/kitchen/dishes/{id}` | Kitchen\MenuController@quickUpdate |
| `DELETE` | `/kitchen/dishes/{id}` | Kitchen\MenuController@deleteDish |
| `POST` | `/kitchen/dishes/{id}/photos` | Kitchen\MenuController@uploadPhoto |
| `DELETE` | `/kitchen/dishes/{id}/photos/{photoId}` | Kitchen\MenuController@deletePhoto |
| `POST` | `/kitchen/documents` | Kitchen\StoreController@uploadDocument |
| `GET` | `/kitchen/earnings` | Kitchen\InsightsController@earnings |
| `PUT` | `/kitchen/hours` | Kitchen\StoreController@updateHours |
| `GET` | `/kitchen/orders` | Kitchen\OrderController@index |
| `GET` | `/kitchen/orders/board` | Kitchen\OrderController@board |
| `GET` | `/kitchen/orders/scheduled` | Kitchen\OrderController@scheduled |
| `GET` | `/kitchen/orders/{order}` | Kitchen\OrderController@show |
| `POST` | `/kitchen/orders/{order}/accept` | Kitchen\OrderController@accept |
| `POST` | `/kitchen/orders/{order}/complete` | Kitchen\OrderController@complete |
| `POST` | `/kitchen/orders/{order}/prep-time` | Kitchen\OrderController@prepTime |
| `POST` | `/kitchen/orders/{order}/ready` | Kitchen\OrderController@ready |
| `POST` | `/kitchen/orders/{order}/reject` | Kitchen\OrderController@reject |
| `POST` | `/kitchen/pause` | Kitchen\StoreController@pause |
| `POST` | `/kitchen/profile` | Kitchen\StoreController@update |
| `GET` | `/kitchen/report` | Kitchen\InsightsController@report |
| `GET` | `/kitchen/reviews` | Kitchen\InsightsController@reviews |
| `POST` | `/kitchen/reviews/{review}/reply` | Kitchen\InsightsController@reply |
| `GET` | `/kitchen/sections` | Kitchen\MenuController@sections |
| `POST` | `/kitchen/sections` | Kitchen\MenuController@saveSection |
| `PUT` | `/kitchen/sections/{id}` | Kitchen\MenuController@saveSection |
| `DELETE` | `/kitchen/sections/{id}` | Kitchen\MenuController@deleteSection |
| `POST` | `/kitchen/submit` | Kitchen\StoreController@submit |
| `POST` | `/kitchen/vacation` | Kitchen\StoreController@vacation |

## Driver app

| Method | Path | Handler |
|---|---|---|
| `GET` | `/driver/earnings` | Driver\EarningsController@summary |
| `GET` | `/driver/jobs` | Driver\JobController@active |
| `POST` | `/driver/jobs/{delivery}/arrived-customer` | Driver\JobController@arrivedAtCustomer |
| `POST` | `/driver/jobs/{delivery}/arrived-kitchen` | Driver\JobController@arrivedAtKitchen |
| `POST` | `/driver/jobs/{delivery}/deliver` | Driver\JobController@deliver |
| `POST` | `/driver/jobs/{delivery}/fail` | Driver\JobController@fail |
| `POST` | `/driver/jobs/{delivery}/pickup` | Driver\JobController@pickUp |
| `POST` | `/driver/jobs/{delivery}/rate` | Driver\JobController@rate |
| `POST` | `/driver/location` | Driver\ShiftController@location |
| `GET` | `/driver/offers` | Driver\JobController@offers |
| `POST` | `/driver/offers/{offer}/accept` | Driver\JobController@accept |
| `POST` | `/driver/offers/{offer}/decline` | Driver\JobController@decline |
| `POST` | `/driver/offline` | Driver\ShiftController@offline |
| `GET` | `/driver/onboarding` | Driver\OnboardingController@status |
| `POST` | `/driver/onboarding` | Driver\OnboardingController@register |
| `POST` | `/driver/onboarding/documents` | Driver\OnboardingController@document |
| `GET` | `/driver/onboarding/kyc` | Driver\OnboardingController@kycConfig |
| `POST` | `/driver/onboarding/submit` | Driver\OnboardingController@submit |
| `POST` | `/driver/onboarding/vehicle` | Driver\OnboardingController@vehicle |
| `POST` | `/driver/online` | Driver\ShiftController@online |
| `POST` | `/driver/selfie-check` | Driver\ShiftController@selfie |
| `GET` | `/driver/trips` | Driver\EarningsController@trips |

## Subscriptions

| Method | Path | Handler |
|---|---|---|
| `GET` | `/billing/{audience}` | BillingController@show |
| `POST` | `/billing/{audience}/plan` | BillingController@changePlan |

## Real-time, payments & webhooks

| Method | Path | Handler |
|---|---|---|
| `GET|POST` | `/broadcasting/auth` | Illuminate\Broadcasting\BroadcastController@authenticate |
| `GET|POST` | `/payments/whish/{payment}/callback` | WebhookController@whishCallback |
| `POST` | `/webhooks/kyc/{provider}` | WebhookController@kyc |

