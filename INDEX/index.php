<?php
$page_title = 'Book Experiences, Create Memories';
include('header.php');

$cat_res = mysqli_query($conn, "SELECT * FROM categories WHERE status = 'active' ORDER BY name ASC LIMIT 8");
$categories = [];
while ($row = mysqli_fetch_assoc($cat_res)) {
    $categories[] = $row;
}

$city_res = mysqli_query($conn, "SELECT DISTINCT city FROM events WHERE status = 'published' AND event_date >= CURDATE() ORDER BY city ASC");
$cities = [];
while ($row = mysqli_fetch_assoc($city_res)) {
    $cities[] = $row['city'];
}

$featured_sql = "
    SELECT e.*, c.name AS category_name,
           (SELECT MIN(t.price) FROM event_tickets t WHERE t.event_id = e.id AND t.status = 'active') AS min_price
    FROM events e
    LEFT JOIN categories c ON c.id = e.category_id
    WHERE e.status = 'published' AND e.featured = 1 AND e.event_date >= CURDATE()
    ORDER BY e.event_date ASC, e.start_time ASC
    LIMIT 8
";
$featured_res = mysqli_query($conn, $featured_sql);
$featured_events = [];
while ($row = mysqli_fetch_assoc($featured_res)) {
    $featured_events[] = $row;
}

$upcoming_sql = "
    SELECT e.*, c.name AS category_name,
           (SELECT MIN(t.price) FROM event_tickets t WHERE t.event_id = e.id AND t.status = 'active') AS min_price
    FROM events e
    LEFT JOIN categories c ON c.id = e.category_id
    WHERE e.status = 'published' AND e.event_date >= CURDATE()
    ORDER BY e.event_date ASC, e.start_time ASC
    LIMIT 6
";
$upcoming_res = mysqli_query($conn, $upcoming_sql);
$upcoming_events = [];
while ($row = mysqli_fetch_assoc($upcoming_res)) {
    $upcoming_events[] = $row;
}
?>

<section class="ev-hero" style="background-image: url('../image/hero.jpg');">
    <div class="ev-hero-overlay"></div>
    <div class="container ev-hero-content text-center">
        <div class="ev-hero-badge">
            <i class="fa-solid fa-sparkles"></i>
            <span>Book Experiences, Create Memories.</span>
        </div>
        <h1 class="ev-hero-title">Discover Events That<br><span class="text-accent">Inspire You</span></h1>
        <p class="ev-hero-subtitle">
            From unforgettable concerts to exclusive experiences, find your next memorable moment with EVENTORA.
        </p>
        <div class="d-flex flex-wrap justify-content-center gap-3">
            <a href="events.php" class="btn-ev-primary px-4 py-3">
                <i class="fa-solid fa-calendar-days"></i> Explore Events
            </a>
            <a href="about.php" class="btn-ev-outline px-4 py-3">
                <i class="fa-solid fa-circle-info"></i> Discover More
            </a>
        </div>

        <form action="events.php" method="GET" class="ev-search-bar text-start mx-auto" style="max-width: 980px;">
            <div class="row g-2 align-items-end">
                <div class="col-lg-4 col-md-6">
                    <label class="ev-label small"><i class="fa-solid fa-magnifying-glass text-accent me-1"></i> Event
                        Name</label>
                    <input type="text" name="q" class="form-control ev-input"
                        placeholder="Search concerts, tech summits...">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="ev-label small"><i class="fa-solid fa-location-dot text-accent me-1"></i> City</label>
                    <select name="city" class="form-select ev-input">
                        <option value="">All Cities</option>
                        <?php foreach ($cities as $c): ?>
                            <option value="<?php echo e($c); ?>"><?php echo e($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-8">
                    <label class="ev-label small"><i class="fa-solid fa-layer-group text-accent me-1"></i>
                        Category</label>
                    <select name="category" class="form-select ev-input">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo (int) $cat['id']; ?>"><?php echo e($cat['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-2 col-md-4">
                    <button type="submit" class="btn-ev-primary w-100" style="padding: 11px 18px;">
                        <i class="fa-solid fa-magnifying-glass"></i> Search
                    </button>
                </div>
            </div>
        </form>
    </div>
</section>

<section class="ev-section">
    <div class="container">
        <div class="ev-section-header d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3">
            <div>
                <div class="ev-eyebrow"><i class="fa-solid fa-layer-group"></i> Categories</div>
                <h2 class="ev-section-title">Explore By Category</h2>
                <p class="ev-section-sub">Browse curated experiences tailored to your interests.</p>
            </div>
            <a href="events.php" class="btn-ev-outline">
                View All <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>

        <?php if (!empty($categories)): ?>
            <div class="row g-3">
                <?php foreach ($categories as $cat): ?>
                    <div class="col-xl-3 col-lg-3 col-md-4 col-sm-6">
                        <a href="events.php?category=<?php echo (int) $cat['id']; ?>" class="ev-category-card">
                            <img src="<?php echo e(image_url($cat['image'], 'events/default.jpg')); ?>"
                                alt="<?php echo e($cat['name']); ?>">
                            <div class="ev-category-overlay">
                                <div class="ev-category-icon">
                                    <i class="fa-solid <?php echo e(category_icon($cat['name'])); ?>"></i>
                                </div>
                                <h3 class="h6 mb-0 text-light"><?php echo e($cat['name']); ?></h3>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="ev-empty-state">
                <i class="fa-solid fa-layer-group"></i>
                <h3 class="h5">No categories available yet</h3>
                <p class="text-muted-ev mb-0">Add event categories from the admin dashboard to display them here.</p>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="ev-section ev-section-alt">
    <div class="container">
        <div class="ev-section-header d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3">
            <div>
                <div class="ev-eyebrow"><i class="fa-solid fa-star"></i> Featured</div>
                <h2 class="ev-section-title">Events Worth Experiencing</h2>
                <p class="ev-section-sub">Handpicked highlights happening soon across major cities.</p>
            </div>
            <a href="events.php?featured=1" class="btn-ev-outline">
                Featured Events <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>

        <?php if (!empty($featured_events)): ?>
            <div class="row g-4">
                <?php foreach ($featured_events as $ev): ?>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="ev-card d-flex flex-column">
                            <div class="ev-event-img-wrap">
                                <img src="<?php echo e(image_url($ev['banner'], 'events/default.jpg')); ?>"
                                    alt="<?php echo e($ev['title']); ?>">
                                <?php if (!empty($ev['category_name'])): ?>
                                    <span class="ev-cat-pill"><?php echo e($ev['category_name']); ?></span>
                                <?php endif; ?>
                                <span class="ev-featured-pill"><i class="fa-solid fa-star me-1"></i>Featured</span>
                            </div>
                            <div class="ev-event-body flex-grow-1">
                                <h3 class="ev-event-title"><?php echo e($ev['title']); ?></h3>
                                <div class="ev-event-meta">
                                    <i class="fa-solid fa-calendar-days"></i>
                                    <span><?php echo e(format_event_date($ev['event_date'])); ?> &bull;
                                        <?php echo e(format_event_time($ev['start_time'])); ?></span>
                                </div>
                                <div class="ev-event-meta">
                                    <i class="fa-solid fa-location-dot"></i>
                                    <span class="text-truncate"><?php echo e($ev['venue']); ?>,
                                        <?php echo e($ev['city']); ?></span>
                                </div>
                                <div class="ev-event-footer">
                                    <div>
                                        <span class="ev-price-label">Starting from</span>
                                        <span
                                            class="ev-price-value"><?php echo $ev['min_price'] !== null ? e(money($ev['min_price'])) : 'TBA'; ?></span>
                                    </div>
                                    <a href="event_details.php?id=<?php echo (int) $ev['id']; ?>"
                                        class="btn-ev-primary py-2 px-3 small">
                                        View Details
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="ev-empty-state">
                <i class="fa-solid fa-star"></i>
                <h3 class="h5">No featured events right now</h3>
                <p class="text-muted-ev mb-3">Check back soon or browse all upcoming published events.</p>
                <a href="events.php" class="btn-ev-primary"><i class="fa-solid fa-calendar-days"></i> Browse Events</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="ev-section">
    <div class="container">
        <div class="ev-section-header d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3">
            <div>
                <div class="ev-eyebrow"><i class="fa-solid fa-clock"></i> Schedule</div>
                <h2 class="ev-section-title">What's Coming Next?</h2>
                <p class="ev-section-sub">Reserve your seats early before popular shows sell out.</p>
            </div>
            <a href="events.php" class="btn-ev-outline">
                View All Events <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>

        <?php if (!empty($upcoming_events)): ?>
            <div class="row g-4">
                <?php foreach ($upcoming_events as $ev): ?>
                    <div class="col-lg-4 col-md-6">
                        <div class="ev-card d-flex flex-column">
                            <div class="ev-event-img-wrap">
                                <img src="<?php echo e(image_url($ev['banner'], 'events/default.jpg')); ?>"
                                    alt="<?php echo e($ev['title']); ?>">
                                <?php if (!empty($ev['category_name'])): ?>
                                    <span class="ev-cat-pill"><?php echo e($ev['category_name']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="ev-event-body flex-grow-1">
                                <h3 class="ev-event-title"><?php echo e($ev['title']); ?></h3>
                                <div class="ev-event-meta">
                                    <i class="fa-solid fa-calendar-days"></i>
                                    <span><?php echo e(format_event_date($ev['event_date'])); ?></span>
                                </div>
                                <div class="ev-event-meta">
                                    <i class="fa-solid fa-location-dot"></i>
                                    <span class="text-truncate"><?php echo e($ev['venue']); ?>,
                                        <?php echo e($ev['city']); ?></span>
                                </div>
                                <div class="ev-event-footer">
                                    <div>
                                        <span class="ev-price-label">Starting from</span>
                                        <span
                                            class="ev-price-value"><?php echo $ev['min_price'] !== null ? e(money($ev['min_price'])) : 'TBA'; ?></span>
                                    </div>
                                    <a href="event_details.php?id=<?php echo (int) $ev['id']; ?>"
                                        class="btn-ev-outline py-2 px-3 small">
                                        <i class="fa-solid fa-ticket"></i> Book Tickets
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="ev-empty-state">
                <i class="fa-solid fa-calendar-xmark"></i>
                <h3 class="h5">No upcoming events scheduled</h3>
                <p class="text-muted-ev mb-0">New events are added regularly. Please visit again soon.</p>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="ev-section ev-section-alt">
    <div class="container">
        <div class="ev-section-header text-center">
            <div class="ev-eyebrow justify-content-center"><i class="fa-solid fa-shield-halved"></i> Why Choose EVENTORA
            </div>
            <h2 class="ev-section-title">Your Experience Matters</h2>
            <p class="ev-section-sub mx-auto">Designed for seamless discovery, safe checkout, and hassle-free entry.</p>
        </div>

        <div class="row g-4">
            <div class="col-lg-3 col-md-6">
                <div class="ev-feature-card">
                    <div class="ev-feature-icon"><i class="fa-solid fa-ticket"></i></div>
                    <h3 class="h5 mb-2">Easy Booking</h3>
                    <p class="text-muted-ev small mb-0">Book your favourite events with a simple, guided ticket
                        selection and booking process.</p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="ev-feature-card">
                    <div class="ev-feature-icon"><i class="fa-solid fa-credit-card"></i></div>
                    <h3 class="h5 mb-2">Secure Payments</h3>
                    <p class="text-muted-ev small mb-0">Enjoy reliable online payment verification through Razorpay with
                        server-side security.</p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="ev-feature-card">
                    <div class="ev-feature-icon"><i class="fa-solid fa-qrcode"></i></div>
                    <h3 class="h5 mb-2">Digital Tickets</h3>
                    <p class="text-muted-ev small mb-0">Receive convenient QR-code-based digital tickets and
                        downloadable PDF passes anytime.</p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="ev-feature-card">
                    <div class="ev-feature-icon"><i class="fa-solid fa-envelope-circle-check"></i></div>
                    <h3 class="h5 mb-2">Instant Confirmation</h3>
                    <p class="text-muted-ev small mb-0">Get booking confirmation, invoice details, and event information
                        directly in your inbox.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="ev-section">
    <div class="container">
        <div class="ev-promo-banner" style="background-image: url('../image/promo.jpg');">
            <div class="ev-promo-content">
                <div class="ev-eyebrow"><i class="fa-solid fa-wand-magic-sparkles"></i> Curated Moments</div>
                <h2 class="ev-section-title mb-3">Make Your Next Experience Unforgettable</h2>
                <p class="text-muted-ev mb-4">
                    Discover exciting events, connect with people and create memories worth sharing.
                </p>
                <a href="events.php" class="btn-ev-primary px-4 py-3">
                    <i class="fa-solid fa-compass"></i> Explore All Events
                </a>
            </div>
        </div>
    </div>
</section>

<section class="ev-section pt-0">
    <div class="container">
        <div class="ev-newsletter-box">
            <div class="row g-4 align-items-center">
                <div class="col-lg-7">
                    <div class="ev-eyebrow"><i class="fa-solid fa-envelope"></i> Stay Connected</div>
                    <h2 class="h3 mb-2">Want Event Updates or Hosting Help?</h2>
                    <p class="text-muted-ev mb-0">
                        Have questions about upcoming shows, group bookings, or hosting your event with EVENTORA? Send
                        us a message and our team will reach out directly.
                    </p>
                </div>
                <div class="col-lg-5 text-lg-end">
                    <div class="d-flex flex-wrap gap-2 justify-content-lg-end">
                        <a href="contact.php" class="btn-ev-primary px-4">
                            <i class="fa-solid fa-paper-plane"></i> Contact Us
                        </a>
                        <a href="register.php" class="btn-ev-outline px-4">
                            <i class="fa-solid fa-user-plus"></i> Create Account
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include('footer.php'); ?>