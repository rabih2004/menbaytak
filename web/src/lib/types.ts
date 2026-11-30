/** Shapes returned by the Laravel API (see backend/app/Http/Resources). */

export type Price = { amount: number; currency: "USD"; formatted: string; lbp: number | null };

export type Badge = { slug: string; name: string; color: string };

export type KitchenCard = {
  id: number;
  slug: string;
  name: string;
  logo: string | null;
  cover: string | null;
  area: string | null;
  lat: number | null;
  lng: number | null;
  rating: number | null;
  rating_count: number;
  is_new: boolean;
  is_open: boolean;
  is_featured: boolean;
  prep_minutes: number;
  distance_km: number | null;
  min_order: Price;
  offers_pickup: boolean;
  badges?: Badge[];
  cuisines?: string[];
};

export type DishCard = {
  id: number;
  slug: string;
  kitchen_id: number;
  name: string;
  photo: string | null;
  price: Price;
  compare_at_price: Price | null;
  serves: number;
  portion_size: string | null;
  prep_minutes: number | null;
  is_main: boolean;
  is_sold_out: boolean;
  portions_left: number | null;
  min_notice_hours: number;
  rating: number | null;
  dietary_tags?: { slug: string; name: string }[];
  kitchen?: { id: number; slug: string; name: string };
};

export type DishOption = {
  id: number;
  name: string;
  name_translations?: Record<string, string>;
  type: "single" | "multiple";
  is_required: boolean;
  min_select: number;
  max_select: number;
  values: { id: number; name: string; name_translations?: Record<string, string>; price: Price }[];
};

export type Dish = DishCard & {
  description: string | null;
  photos: { id: number; url: string }[];
  available_days: number[] | null;
  category: { id: number; name: string } | null;
  allergens?: { slug: string; name: string }[];
  options?: DishOption[];
  translations?: { name: Record<string, string>; description: Record<string, string> };
};

export type Kitchen = KitchenCard & {
  story: string | null;
  social_links: Record<string, string> | null;
  delivery_radius_km: number;
  offers_platform_delivery: boolean;
  offers_own_delivery: boolean;
  order_cutoff_time: string | null;
  is_paused: boolean;
  on_vacation: boolean;
  hours?: { day: number; opens_at: string | null; closes_at: string | null; is_closed: boolean }[];
  albums?: { id: number; title: string; media: { type: string; url: string; thumbnail: string; caption: string | null }[] }[];
  menu?: { id: number; name: string; dishes: DishCard[] }[];
  translations?: { name: Record<string, string>; story: Record<string, string> };
};

export type HomeFeed = {
  is_serviceable: boolean;
  zone: { id: number; name: string } | null;
  banners: { id: number; title: string; subtitle: string | null; image: string; link_type: string | null; link_value: string | null }[];
  categories: { id: number; slug: string; name: string; icon: string | null }[];
  dish_of_the_day: DishCard | null;
  featured: KitchenCard[];
  top_rated: KitchenCard[];
  nearby: KitchenCard[];
};

export type Meta = {
  locales: string[];
  exchange_rate: number | null;
  payment_methods: { value: string; label: string }[];
  categories: { id: number; slug: string; name: string; icon: string | null; is_seasonal: boolean }[];
  cuisines: { id: number; slug: string; name: string }[];
  dietary_tags: { id: number; slug: string; name: string }[];
  allergens: { id: number; slug: string; name: string }[];
  review_tags: Record<string, { id: number; name: string; sentiment: string }[]>;
  texts: Record<string, string>;
  pages: string[]; // published CMS page slugs
};

export type Address = {
  id: number;
  label: string;
  lat: number;
  lng: number;
  area: string | null;
  street: string | null;
  building: string | null;
  floor: string | null;
  apartment: string | null;
  landmark: string | null;
  contact_phone: string | null;
  zone_id: number | null;
  is_serviceable: boolean;
  is_default: boolean;
};

export type User = {
  id: number;
  name: string;
  phone: string | null;
  email: string | null;
  avatar: string | null;
  locale: string;
  referral_code: string;
  needs_profile: boolean;
  default_mode?: "customer" | "kitchen" | "driver"; // mode the mobile app opens in
  roles: { kitchen?: { id: number; status: string } | null; driver?: { id: number; status: string; kyc_status: string } | null };
  wallet_balance?: Price;
};

export type OrderStatus = "pending_payment" | "scheduled" | "placed" | "accepted" | "preparing" | "ready" | "picked_up" | "on_the_way" | "delivered" | "rejected" | "cancelled" | "failed";

export type Order = {
  id: number;
  number: string;
  status: OrderStatus;
  status_label: string;
  fulfilment: "delivery" | "pickup";
  delivery_by: "platform" | "kitchen" | null;
  scheduled_for: string | null;
  leave_at_door: boolean;
  notes: string | null;
  payment_method: string;
  payment_status: string;
  subtotal: Price;
  discount: Price;
  delivery_fee: Price;
  tip: Price;
  total: Price;
  total_lbp: number | null;
  delivery_pin?: string;
  pickup_code?: string;
  address: Record<string, string | number | null> | null;
  kitchen?: { id: number; slug: string; name: string; logo: string | null; area: string | null; lat: number; lng: number };
  customer?: { name: string };
  items?: { id: number; dish_id: number | null; name: string; quantity: number; unit_price: Price; line_total: Price; notes: string | null; options: { option: string; value: string; price: Price }[] }[];
  driver?: {
    id: number;
    first_name: string;
    photo: string | null;
    vehicle: { type: string; color: string | null; plate: string | null } | null;
    rating: number | null;
    is_verified: boolean;
    background_checked: boolean;
    lat: number | null;
    lng: number | null;
  };
  delivery?: { id: number; status: string; fee: Price; distance_km: number | null; assigned_at: string | null; picked_up_at: string | null };
  timeline?: { status: string; event: string | null; at: string }[];
  can_cancel: boolean;
  can_review: boolean;
  prep_minutes: number | null;
  accept_deadline_at: string | null;
  estimated_ready_at: string | null;
  estimated_delivery_at: string | null;
  created_at: string;
  delivered_at: string | null;
  cancel_reason: string | null;
  tax?: Price;
  tax_rate?: number;
  business?: {
    company_id: number;
    company: string | null;
    branch_id: number | null;
    branch: string | null;
    po_number: string | null;
    invoice: { id: number; number: string; status: string; balance_due: number; due_at: string | null } | null;
  };
};

export type Quote = {
  kitchen_id: number;
  items: { dish_id: number; name: string; quantity: number; unit_price: number; options_price: number; line_total: number }[];
  subtotal: number;
  discount: number;
  delivery_fee: number;
  fee_breakdown: Record<string, number>;
  tip: number;
  total: number;
  total_lbp: number | null;
  exchange_rate: number | null;
  distance_km: number | null;
  estimated_minutes: number | null;
  coupon: string | null;
  scheduled_for: string | null;
  tax?: number;
  tax_rate?: number;
  price_list?: string | null;
  credit_available?: number;
};

// ---- Business (B2B) ------------------------------------------------------

export type CompanyRole = "owner" | "buyer" | "viewer";

export type Branch = {
  id: number;
  name: string;
  contact_name: string | null;
  contact_phone: string | null;
  area: string | null;
  street: string | null;
  building: string | null;
  floor: string | null;
  directions: string | null;
  lat: number;
  lng: number;
  is_active: boolean;
};

export type BusinessAccount = {
  id: number;
  name: string;
  type: "supermarket" | "restaurant" | "cloud_kitchen" | "other";
  status: "pending" | "active" | "suspended";
  my_role: CompanyRole;
  can_order: boolean;
  price_list: string | null;
  tax_exempt: boolean;
  credit: {
    limit: number;
    owed: number;
    pending_orders: number;
    available: number;
    payment_terms_days: number;
    has_overdue: boolean;
  };
  branches: Branch[];
};

export type BusinessMember = { id: number; name: string | null; phone: string | null; role: CompanyRole; branch_id: number | null; branch: string | null };

export type BusinessPrices = {
  price_list: string | null;
  default_discount_percent: number;
  prices: Record<string, { catalogue_price: number; price: number; tiers: { min_quantity: number; price: number }[] }>;
};

export type Invoice = {
  id: number;
  number: string;
  status: "open" | "paid" | "void";
  total: number;
  amount_paid: number;
  balance_due: number;
  issued_at: string | null;
  due_at: string | null;
  overdue: boolean;
  paid_at: string | null;
};

export type InvoiceDetail = Invoice & {
  lines: { description: string; quantity: number; unit_price: number; total: number }[];
  subtotal: number;
  discount: number;
  tax: number;
  order_id: number | null;
  company: { name: string; legal_name: string | null; tax_number: string | null };
};

export type Statement = {
  company: string;
  from: string;
  to: string;
  opening_balance: number;
  closing_balance: number;
  entries: { date: string; type: string | null; description: string | null; debit: number; credit: number; balance: number }[];
  open_invoices: { number: string; total: number; balance_due: number; due_at: string | null; overdue: boolean }[];
};

export type Paginated<T> = { data: T[]; meta?: { current_page: number; last_page: number; total: number }; links?: unknown };
