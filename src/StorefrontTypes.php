<?php

declare(strict_types=1);

namespace Waysdrop\Types;

/**
 * Storefront API shapes (`$client->storefront`, `/api/stores`, API 3.1.0) for static analysis
 * and IDE autocomplete. Field for field the same as the Node SDK's `src/storefront.ts`.
 *
 * - A field the API sends as `null` is `T|null` (the key is always there). An optional request
 *   field is `key?:` and is left out of the JSON when unset: never send `null`.
 * - Money is `MoneyWire` (integer minor units in a string), never a float.
 * - Enums that come back from the server are open (`'A'|'B'|string`): an unknown value is still
 *   a valid response. Request enums are closed.
 * - Request shapes that name exactly one thing are unions of array shapes: a stock row has one of
 *   `sku`, `variantId`, `productId`; a bag item a `variantId` (with an optional `productId`) or a
 *   `productId`; a delivery has three shapes; a sign-in contact is `phone` or `email`. The SDK
 *   sends what it is given: the server answers `ONE_IDENTIFIER` or 400.
 * - Objects the API sends as maps (`options`) are PHP arrays; an EMPTY map encodes as `[]`, so
 *   send `new \stdClass()` for an empty `options`.
 *
 * @phpstan-import-type MoneyWire from ResponseTypes
 * @phpstan-import-type DeliveryStatus from ResponseTypes
 *
 * Paging
 * @phpstan-type StorefrontPageInfo array{limit: int, nextCursor: string|null}
 * @phpstan-type StorefrontPageParams array{limit?: int, cursor?: string}
 *
 * Shared shapes
 * @phpstan-type StorefrontImageSize array{width: int, webp: string, avif: string}
 * @phpstan-type StorefrontImage array{url: string, width: int|null, height: int|null, sizes: list<StorefrontImageSize>}
 * @phpstan-type StorefrontWeekday 'SUNDAY'|'MONDAY'|'TUESDAY'|'WEDNESDAY'|'THURSDAY'|'FRIDAY'|'SATURDAY'|string
 * @phpstan-type StorefrontOpeningDay array{day: StorefrontWeekday, opens: string, closes: string}
 * @phpstan-type StorefrontHours array{openNow: bool|null, takingOrders: bool, opensAt: string|null, closedUntil: string|null, timezone: string, openingHours: list<StorefrontOpeningDay>}
 * @phpstan-type StorefrontReturnPayer 'STORE'|'CUSTOMER'|'SPLIT'|string
 * `takingOrders` is false while suspended, switched off or "Unavailable", and during a planned
 * holiday; `closedUntil` is then when it opens again, else null.
 * @phpstan-type StorefrontStore StorefrontHours&array{
 *   id: string,
 *   name: string|null,
 *   tag: string|null,
 *   tagline: string|null,
 *   logo: StorefrontImage|null,
 *   description: string|null,
 *   currency: string,
 *   support: array{email: string|null, phone: string|null},
 *   returnPolicy: array{accepted: bool, windowDays: int|null, note: string|null, paidBy: StorefrontReturnPayer|null, storeShareBps: int|null}|null,
 *   updatedAt: string
 * }
 * @phpstan-type StorefrontBranch StorefrontHours&array{
 *   id: string,
 *   name: string|null,
 *   main: bool,
 *   address: array{line1: string, line2: string|null, city: string|null, state: string|null, postalCode: string|null, country: string, countryCode: string|null}|null,
 *   location: array{lat: float, lon: float, lng: float}|null,
 *   pickup: bool,
 *   updatedAt: string
 * }
 * @phpstan-type StorefrontStockState 'IN_STOCK'|'LOW_STOCK'|'SOLD_OUT'|'UNLIMITED'|string
 * @phpstan-type StorefrontVariant array{
 *   id: string|null,
 *   sku: string|null,
 *   options: array<string, string>,
 *   image: StorefrontImage|null,
 *   price: MoneyWire,
 *   compareAt: MoneyWire|null,
 *   offerEndsAt: string|null,
 *   currency: string,
 *   available: int|null,
 *   stockState: StorefrontStockState
 * }
 * @phpstan-type StorefrontAttribute array{key: string, value: string}
 * @phpstan-type StorefrontProductOption array{name: string, values: list<string>}
 * @phpstan-type StorefrontProduct array{
 *   id: string,
 *   slug: string,
 *   name: string,
 *   sku: string|null,
 *   description: string|null,
 *   images: list<StorefrontImage>,
 *   category: list<string>,
 *   attributes: list<StorefrontAttribute>,
 *   options: list<StorefrontProductOption>,
 *   variants: list<StorefrontVariant>,
 *   needsChoices: bool,
 *   takesPriceOffers: bool,
 *   weightGrams: int,
 *   updatedAt: string,
 *   condition?: 'NEW'|'USED'|string|null
 * }
 * @phpstan-type ListStorefrontProductsParams array{
 *   limit?: int,
 *   cursor?: string,
 *   q?: string,
 *   category?: string,
 *   tags?: list<StorefrontAttribute>,
 *   ids?: list<string>,
 *   updatedSince?: \DateTimeInterface|string,
 *   currency?: string
 * }
 *
 * Offers
 * @phpstan-type StorefrontOfferKind 'DISCOUNT'|'BXGY'|'QTY_TIERS'|'SPEND_TIERS'|'GIFT'|'FREE_DELIVERY'|string
 * @phpstan-type StorefrontOffer array{
 *   id: string,
 *   title: string,
 *   subtitle: string,
 *   note: string|null,
 *   name: string|null,
 *   description: string|null,
 *   kind: StorefrontOfferKind,
 *   appliesTo: 'ITEMS'|'DELIVERY_FEE'|'SERVICE_FEE'|string,
 *   percentOff: string|null,
 *   amountOff: MoneyWire|null,
 *   maxDiscount: MoneyWire|null,
 *   buyGet: array{buy: int, get: int}|null,
 *   tiers: list<array{minQuantity: int|null, minSpend: MoneyWire|null, percentOff: string|null, amountOff: MoneyWire|null}>,
 *   gift: array{productId: string, name: string, unitsLeft: int|null}|null,
 *   minSpend: MoneyWire|null,
 *   maxSpend: MoneyWire|null,
 *   products: list<array{id: string, name: string}>,
 *   audience: 'EVERYONE'|'PAST_BUYERS'|string,
 *   endsAt: string|null
 * }
 * @phpstan-type ListStorefrontOffersParams array{limit?: int, cursor?: string, currency?: string}
 *
 * Stock
 * `branchProductId` and `branchVariantId` are this branch's own ids: to sell from the branch, quote
 * and order with `branchVariantId`, or `branchProductId` when that is null (no variants). `productId`
 * and `variantId` are the store's own, which sell from the main store.
 * @phpstan-type StorefrontBranchStock array{productId: string|null, variantId: string|null, branchProductId: string, branchVariantId: string|null, sku: string|null, available: int|null, stockState: StorefrontStockState}
 * Exactly one identifier per row. `expected` is the `available` you last read, as listed (min(product, variant)
 * for a variant capped by its product): the row is set only if the listed figure is still that, read under the
 * lock. A CONFLICT row's `available` is the current listed figure.
 * @phpstan-type StorefrontStockRow array{sku: string, available: int, expected?: int}|array{variantId: string, available: int, expected?: int}|array{productId: string, available: int, expected?: int}
 * @phpstan-type StorefrontStockRowErrorCode 'STOCK_CHANGED'|'NOT_FOUND'|'AMBIGUOUS_SKU'|'VARIANT_REQUIRED'|'DUPLICATE_ROW'|'ONE_IDENTIFIER'|'TRY_AGAIN'|'REFUSED'|string
 * @phpstan-type StorefrontStockResult array{
 *   index: int,
 *   status: 'UPDATED'|'UNCHANGED'|'CONFLICT'|'FAILED'|string,
 *   available: int|null,
 *   error: array{code: StorefrontStockRowErrorCode, message: string}|null
 * }
 * @phpstan-type StorefrontStockPushResult array{updated: int, unchanged: int, conflicts: int, failed: int, items: list<StorefrontStockResult>}
 *
 * Product sync
 * @phpstan-type StorefrontSyncPrice array{amountMinor: string, currency: string}
 * @phpstan-type StorefrontSyncVariant array{sku?: string, options: array<string, string>|\stdClass, price?: StorefrontSyncPrice, image?: string}
 * @phpstan-type StorefrontSyncProduct array{
 *   sku: string,
 *   name?: string,
 *   description?: string,
 *   price?: StorefrontSyncPrice,
 *   images?: list<string>,
 *   category?: list<string>,
 *   weightGrams?: int,
 *   attributes?: list<StorefrontAttribute>,
 *   options?: list<StorefrontProductOption>,
 *   variants?: list<StorefrontSyncVariant>,
 *   status?: 'PUBLISHED'|'UNPUBLISHED',
 *   condition?: 'NEW'|'USED'|null
 * }
 * @phpstan-type StorefrontProductSyncRequest array{branchId?: string, products: list<StorefrontSyncProduct>}
 * @phpstan-type StorefrontSyncRowErrorCode 'FIELDS_REQUIRED'|'PRICE_REQUIRED'|'PRICE_TOO_PRECISE'|'CURRENCY_MISMATCH'|'ATTRIBUTES_INVALID'|'OPTIONS_AND_VARIANTS'|'OPTION_TYPES_CHANGED'|'VARIANT_OPTIONS'|'VARIANT_SKU_REPEATED'|'VARIANT_IMAGE'|'IMAGE_HOST_NOT_ALLOWED'|'IMAGE_REFUSED'|'SKU_OF_DELETED_PRODUCT'|'DUPLICATE_ROW'|'TRY_AGAIN'|'REFUSED'|string
 * @phpstan-type StorefrontSyncResult array{
 *   index: int,
 *   sku: string,
 *   status: 'CREATED'|'UPDATED'|'UNCHANGED'|'FAILED'|string,
 *   productId: string|null,
 *   imagesPending: bool,
 *   error: array{code: StorefrontSyncRowErrorCode, message: string}|null
 * }
 * @phpstan-type StorefrontProductSyncResult array{created: int, updated: int, unchanged: int, failed: int, items: list<StorefrontSyncResult>}
 *
 * Bag, delivery, quote
 * @phpstan-type StorefrontAddressInput array{
 *   label?: string,
 *   address?: string,
 *   floor?: string,
 *   contactName?: string,
 *   contactPhone?: string,
 *   contactEmail?: string,
 *   additionalNote?: string,
 *   lat?: float,
 *   lon?: float,
 *   googlePlaceId?: string,
 *   pinSource?: 'CONFIRMED_PIN'|'GPS'|'PLACE'|'GEOCODE',
 *   gpsAccuracyM?: int,
 *   gpsFixAt?: string
 * }
 * @phpstan-type StorefrontBagItemOption array{optionId: string, itemIds: list<string>}
 * A `variantId` (with an optional `productId`), or a `productId` alone.
 * @phpstan-type StorefrontBagItem array{variantId: string, productId?: string, quantity: int, options?: list<StorefrontBagItemOption>, priceOfferId?: string}|array{productId: string, quantity: int, options?: list<StorefrontBagItemOption>, priceOfferId?: string}
 * @phpstan-type StorefrontSpeed 'PRIORITY'|'STANDARD'|'SCHEDULED'|string
 * `DELIVERY` without `SCHEDULED` takes no date or slot; with `SCHEDULED` it needs both; `PICKUP` takes only `branchId` and `notes`.
 * @phpstan-type StorefrontDelivery array{method: 'DELIVERY', address?: StorefrontAddressInput, speed?: 'PRIORITY'|'STANDARD', notes?: string}|array{method: 'DELIVERY', address?: StorefrontAddressInput, speed?: 'SCHEDULED', date: string, slot: string, notes?: string}|array{method: 'PICKUP', branchId?: string, notes?: string}
 * @phpstan-type StorefrontQuoteRequest array{items: list<StorefrontBagItem>, codes?: list<string>, delivery?: StorefrontDelivery}
 * @phpstan-type StorefrontLineIssueCode 'INSUFFICIENT_STOCK'|'PRODUCT_UNAVAILABLE'|'STORE_UNAVAILABLE'|'DELIVERY_BLOCKED'|'PICKUP_UNAVAILABLE'|'INVALID_OPTIONS'|'PRICE_OFFER_UNAVAILABLE'|string
 * The store's price, a promotion (deal, offer or gift), or an agreed price offer.
 * @phpstan-type StorefrontPriceSource 'LIST'|'OFFER'|'PRICE_OFFER'|string
 * Why a price offer cannot be used on a line.
 * @phpstan-type StorefrontPriceOfferMissReason 'EXPIRED'|'QUANTITY_CHANGED'|'PRODUCT_CHANGED'|'CURRENCY'|'IN_USE'|string
 * @phpstan-type StorefrontBagLine array{
 *   item: int|null,
 *   productId: string,
 *   variantId: string|null,
 *   name: string,
 *   quantity: int,
 *   unitPrice: MoneyWire,
 *   gross: MoneyWire,
 *   discount: MoneyWire,
 *   net: MoneyWire,
 *   priceSource: StorefrontPriceSource,
 *   priceOfferId: string|null,
 *   giftOfferId: string|null,
 *   issue: array{code: StorefrontLineIssueCode, message: string, available: int|null, reason: StorefrontPriceOfferMissReason|null}|null
 * }
 * @phpstan-type StorefrontPickupPlace array{addressLine1: string, area: string|null, landmark: string|null, countryCode: string|null, lat: float|null, lon: float|null}
 * @phpstan-type StorefrontPodBlock 'STORE_OFF'|'PICKUP'|'OVER_LIMIT'|'UNDER_MINIMUM'|'BUYER_BLOCKED'|'NOTHING_TO_COLLECT'|'PHONE_REQUIRED'|'UNAVAILABLE'|string
 * `opening.closedUntil` is set during the seller's planned holiday, and `closedUntilLabel` is the
 * same in the seller's time, ready to show.
 * @phpstan-type StorefrontShipment array{
 *   branchId: string,
 *   name: string,
 *   method: 'DELIVERY'|'PICKUP'|string,
 *   status: 'PRICED'|'NEEDS_ADDRESS'|'BLOCKED'|string,
 *   fee: MoneyWire,
 *   feeBeforeDiscount: MoneyWire,
 *   serviceFee: MoneyWire,
 *   total: MoneyWire,
 *   distanceKm: float|null,
 *   etaSeconds: int|null,
 *   opening: array{isOpenNow: bool|null, opensAt: string|null, opensLabel: string|null, closedUntil: string|null, closedUntilLabel: string|null},
 *   pickup: array{available: bool, location: StorefrontPickupPlace|null},
 *   payOnDelivery: array{available: bool, reason: StorefrontPodBlock|null, collect: MoneyWire|null},
 *   issues: list<array{code: StorefrontLineIssueCode, message: string}>,
 *   lines: list<StorefrontBagLine>
 * }
 * @phpstan-type StorefrontCodeRefusal 'UNKNOWN_CODE'|'NOT_FOR_THESE_STORES'|'NOT_FOR_THESE_ITEMS'|'NOT_ELIGIBLE'|'MISCONFIGURED'|'ONE_PLATFORM_CODE'|'ONE_STORE_CODE_PER_STORE'|'USED_UP'|'OWN_STORE'|'STORE_FUNDED_ONLY'|'NOT_APPLIED'|string
 * On offers and progress, `kind` and `mechanic` hold the same value.
 * @phpstan-type StorefrontBagQuote array{
 *   currency: string,
 *   orderable: bool,
 *   shipments: list<StorefrontShipment>,
 *   offers: list<array{id: string|null, name: string|null, code: string|null, kind: StorefrontOfferKind, mechanic: StorefrontOfferKind, saving: MoneyWire}>,
 *   refusedCodes: list<array{code: string, reasonCode: StorefrontCodeRefusal, reason: string}>,
 *   progress: list<array{offerId: string, kind: StorefrontOfferKind, mechanic: StorefrontOfferKind, text: string, moreUnits: int|null, moreAmount: MoneyWire|null, progressBps: int}>,
 *   deliveryChoices: list<array{speed: StorefrontSpeed, available: bool, needs: list<'date'|'slot'|string>, fee: MoneyWire|null, total: MoneyWire|null}>,
 *   totals: array{items: MoneyWire, discount: MoneyWire, delivery: MoneyWire, serviceFee: MoneyWire, total: MoneyWire, dueNow: MoneyWire, dueOnDelivery: MoneyWire},
 *   expectedTotalMinor: string
 * }
 *
 * Shoppers: exactly one of phone and email.
 * @phpstan-type StorefrontContact array{phone: string}|array{email: string}
 * @phpstan-type StorefrontLoginCodeRequest array{phone: string, shopperIp?: string}|array{email: string, shopperIp?: string}
 * @phpstan-type StorefrontLoginCodeSent array{loginId: string, channel: 'sms'|'email'|string, expiresInSeconds: int}
 * @phpstan-type StorefrontVerifyRequest array{phone: string, loginId: string, code: string}|array{email: string, loginId: string, code: string}
 * The token ends at `expiresAt` if unused (30 minutes after its last use; every call with it moves
 * that) and at `sessionEndsAt` however much it is used (2 hours after sign-in). It never changes.
 * @phpstan-type StorefrontShopperSession array{shopperToken: string, expiresAt: string, sessionEndsAt: string, canOrder: bool}
 * @phpstan-type StorefrontOrderStatus 'PENDING_PAYMENT'|'PENDING'|'CONFIRMED'|'PROCESSING'|'COMPLETED'|'DECLINED'|'CANCELLED'|string
 * @phpstan-type StorefrontPaymentState 'PENDING'|'PAID'|'PAY_ON_DELIVERY'|'NOT_PAID'|'REFUNDING'|'REFUNDED'|string
 * @phpstan-type StorefrontOrderSummary array{
 *   orderId: string,
 *   orderNumber: string,
 *   branchId: string,
 *   branchName: string|null,
 *   status: StorefrontOrderStatus,
 *   method: 'DELIVERY'|'PICKUP'|string,
 *   placedAt: string,
 *   total: MoneyWire,
 *   payment: StorefrontPaymentState,
 *   checkoutId: string|null,
 *   paymentReference: string|null
 * }
 * Orders paid together share `checkoutId` (the webhooks carry it too) and `paymentReference` (the
 * `ref` your return page gets). Both are null on an old order. `updatedAt` is the last change to the
 * order, its delivery or its refund.
 * @phpstan-type StorefrontOrderListItem StorefrontOrderSummary&array{updatedAt: string}
 * @phpstan-type ListStorefrontOrdersParams array{updatedSince?: \DateTimeInterface|string, limit?: int, cursor?: string}
 * @phpstan-type StorefrontShopper array{name: string|null, phone: string|null, email: string|null, canOrder: bool, expiresAt: string, sessionEndsAt: string, orders: array{items: list<StorefrontOrderSummary>, page: StorefrontPageInfo}}
 *
 * Orders
 * @phpstan-type StorefrontCreateOrderRequest array{
 *   items: list<StorefrontBagItem>,
 *   codes?: list<string>,
 *   delivery: StorefrontDelivery,
 *   expectedTotalMinor: string,
 *   currency: string,
 *   payOnDelivery?: bool,
 *   returnUrl: string,
 *   cancelUrl: string
 * }
 * @phpstan-type StorefrontOrderPlaced array{
 *   orders: list<array{orderId: string, orderNumber: string, branchId: string, status: StorefrontOrderStatus, total: MoneyWire}>,
 *   checkoutId: string,
 *   paymentReference: string|null,
 *   total: MoneyWire,
 *   dueNow: MoneyWire,
 *   dueOnDelivery: MoneyWire,
 *   paymentUrl: string|null,
 *   cancelUrlUsed: bool|null,
 *   payBefore: string|null
 * }
 * @phpstan-type StorefrontOrder StorefrontOrderSummary&array{
 *   preparation: 'PREPARING'|'READY_FOR_PICKUP'|string|null,
 *   deliveryStatus: DeliveryStatus|null,
 *   items: list<array{orderItemId: string, productId: string|null, variantId: string|null, name: string, quantity: int, gift: bool, priceSource: StorefrontPriceSource, priceOfferId: string|null, total: MoneyWire|null}>,
 *   totals: array{total: MoneyWire, dueOnDelivery: MoneyWire},
 *   paymentUrl: string|null,
 *   payBefore: string|null,
 *   trackingUrl: string|null,
 *   proofOfDelivery: array{step: 'NOT_YET'|'CODE_NEEDED'|'DONE'|'NOT_NEEDED'|string, completedAt: string|null},
 *   pickup: array{location: StorefrontPickupPlace|null, readyAt: string|null, collectBy: string|null, expired: bool}|null
 * }
 *
 * Price offers. Open: AWAITING_STORE, AWAITING_CUSTOMER, ACCEPTED. Treat an unknown status as ended.
 * @phpstan-type StorefrontPriceOfferStatus 'AWAITING_STORE'|'AWAITING_CUSTOMER'|'ACCEPTED'|'USED'|'LAPSED'|'DECLINED'|'WITHDRAWN'|'EXPIRED'|'CANCELLED'|string
 * @phpstan-type StorefrontPriceOfferWindows array{storeReplyHours: int, customerReplyHours: int, holdHours: int}
 * @phpstan-type StorefrontPriceOfferItem array{variantId: string, productId?: string, quantity: int}|array{productId: string, quantity: int}
 * `minUnitPrice` is Waysdrop's rule for every store, never the store's own lowest price.
 * @phpstan-type StorefrontPriceOfferBounds array{productId: string, variantId: string|null, quantity: int, listUnitPrice: MoneyWire, minUnitPrice: MoneyWire, maxUnitPrice: MoneyWire, step: MoneyWire, triesLeft: array{left: int, max: int, from: string|null}, windows: StorefrontPriceOfferWindows}
 * `unitPriceMinor` is the price for ONE, in minor units of the listed price's currency.
 * @phpstan-type StorefrontMakePriceOfferRequest array{variantId: string, productId?: string, quantity: int, options?: list<StorefrontBagItemOption>, unitPriceMinor: string}|array{productId: string, quantity: int, options?: list<StorefrontBagItemOption>, unitPriceMinor: string}
 * @phpstan-type StorefrontPriceOffer array{
 *   id: string,
 *   status: StorefrontPriceOfferStatus,
 *   branchId: string,
 *   productId: string,
 *   variantId: string|null,
 *   name: string,
 *   image: string|null,
 *   variantNames: list<string>,
 *   options: list<StorefrontBagItemOption>,
 *   quantity: int,
 *   listUnitPrice: MoneyWire,
 *   shopperLastPrice: MoneyWire|null,
 *   storeLastPrice: MoneyWire|null,
 *   agreedUnitPrice: MoneyWire|null,
 *   replyBy: string|null,
 *   holdUntil: string|null,
 *   windows: StorefrontPriceOfferWindows,
 *   declineReason: string|null,
 *   counterRange: array{min: MoneyWire, max: MoneyWire}|null,
 *   actions: list<'ACCEPT'|'COUNTER'|'DECLINE'|'WITHDRAW'|string>,
 *   canOrder: bool,
 *   orderId: string|null,
 *   tryAgain: array{allowed: bool, from: string|null, reason: string|null, left: int}|null,
 *   history: list<array{by: 'SHOPPER'|'STORE'|'SYSTEM'|string, action: string, unitPrice: MoneyWire|null, at: string}>,
 *   createdAt: string
 * }
 *
 * Returns
 * @phpstan-type StorefrontReturnReason 'WRONG_ITEM'|'DAMAGED'|'NOT_AS_DESCRIBED'|'CHANGED_MIND'|'OTHER'
 * @phpstan-type StorefrontReturnIneligibleReason 'NO_RETURN_POLICY'|'RETURNS_NOT_ACCEPTED'|'NOT_DELIVERED'|'WINDOW_CLOSED'|'RETURN_EXISTS'|'NOT_SUPPORTED'|'NEEDS_SUPPORT'|string
 * @phpstan-type StorefrontReturnFee array{total: MoneyWire, storePays: MoneyWire, shopperPays: MoneyWire}
 * `DUE`: on its way. `DECLINED`: no refund. `NEEDS_SUPPORT`: Waysdrop support is finishing it by
 * hand, so it is not a "no".
 * @phpstan-type StorefrontRefundStatus 'AWAITING_STORE'|'DISPUTED'|'DUE'|'REFUNDED'|'DECLINED'|'NEEDS_SUPPORT'|string
 * @phpstan-type StorefrontReturn array{
 *   orderId: string,
 *   eligible: bool,
 *   reason: StorefrontReturnIneligibleReason|null,
 *   returnBy: string|null,
 *   items: list<array{orderItemId: string, productId: string|null, name: string, quantity: int}>,
 *   reasons: list<StorefrontReturnReason|string>,
 *   activeReturn: array{
 *     status: 'REQUEST_CREATED'|'ASSIGNING'|'PACKAGE_ASSIGNED'|'PACKAGE_COLLECTED'|'IN_TRANSIT'|'DELIVERED'|'PARTIALLY_DELIVERED'|'RETURNED'|'CANCELLED'|string,
 *     fee: StorefrontReturnFee,
 *     returnReason: array{reason: StorefrontReturnReason|string, note: string|null, storeFault: bool}|null,
 *     refund: array{
 *       status: StorefrontRefundStatus,
 *       receivedAt: string,
 *       storeDecideBy: string,
 *       storeConfirmedAt: string|null,
 *       amounts: array{items: MoneyWire, cover: MoneyWire, deducted: MoneyWire, buyer: MoneyWire, store: MoneyWire}|null,
 *       settledAt: string|null
 *     }|null
 *   }|null
 * }
 * @phpstan-type StorefrontReturnQuoteRequest array{items: list<array{orderItemId: string, quantity: int}>, reason: StorefrontReturnReason, note?: string}
 * @phpstan-type StorefrontReturnQuote array{quoteId: string, expiresAt: string, fee: StorefrontReturnFee, bookable: bool}
 * @phpstan-type StorefrontReturnBookRequest array{quoteId: string, reason: StorefrontReturnReason}
 *
 * Webhooks (v2). Verify the signature of the raw body first (see Waysdrop\Webhooks).
 * @phpstan-type StorefrontWebhookEventType 'product.updated'|'product.deleted'|'inventory.updated'|'offer.updated'|'store.updated'|'price_offer.updated'
 * @phpstan-type StorefrontProductEventObject array{object: 'product', id: string, storeId: string, slug: string|null, sku: string|null, name: string|null, updatedAt: string, status: 'PUBLISHED'|'UNPUBLISHED'|'DELETED'}
 * `id` is `<branchId>:<item id>`: NOT a UUID, never parse it as one.
 * @phpstan-type StorefrontInventoryEventObject array{object: 'inventory', id: string, storeId: string, branchId: string, productId: string|null, variantId: string|null, sku: string|null, available: int|null, stockState: StorefrontStockState, updatedAt: string}
 * @phpstan-type StorefrontOfferEventObject array{object: 'offer', id: string, storeId: string, title: string|null, live: bool, endsAt: string|null, updatedAt: string}
 * @phpstan-type StorefrontReloadList 'products'|'inventory'|'offers'
 * @phpstan-type StorefrontStoreEventObject array{object: 'store', id: string, name: string|null, reload: list<StorefrontReloadList>, updatedAt: string}
 * A price offer after one change; it never says who the shopper is. `turn` is who answers next.
 * @phpstan-type StorefrontPriceOfferEventObject array{object: 'price_offer', id: string, storeId: string, productId: string, variantId: string|null, quantity: int, status: StorefrontPriceOfferStatus, turn: 'SHOPPER'|'STORE'|null, listUnitPrice: MoneyWire, lastUnitPrice: MoneyWire, agreedUnitPrice: MoneyWire|null, replyBy: string|null, holdUntil: string|null, updatedAt: string}
 * @phpstan-type StorefrontEventEnvelope array{id: string, apiVersion: string, createdAt: string, livemode: bool, account: array{id: string}, sequence: int}
 * The v2 envelope, keyed by `type`.
 * @phpstan-type StorefrontWebhookEvent (StorefrontEventEnvelope&array{type: 'product.updated', data: array{object: StorefrontProductEventObject&array{status: 'PUBLISHED'|'UNPUBLISHED'}}})|(StorefrontEventEnvelope&array{type: 'product.deleted', data: array{object: StorefrontProductEventObject&array{status: 'DELETED'}}})|(StorefrontEventEnvelope&array{type: 'inventory.updated', data: array{object: StorefrontInventoryEventObject}})|(StorefrontEventEnvelope&array{type: 'offer.updated', data: array{object: StorefrontOfferEventObject}})|(StorefrontEventEnvelope&array{type: 'store.updated', data: array{object: StorefrontStoreEventObject}})|(StorefrontEventEnvelope&array{type: 'price_offer.updated', data: array{object: StorefrontPriceOfferEventObject}})
 */
final class StorefrontTypes
{
}
