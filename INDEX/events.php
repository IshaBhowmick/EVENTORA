<?php
$page_title = 'Explore Events';
include('header.php');

$search = trim((string)($_GET['q'] ?? ''));
$category_id = (int)($_GET['category'] ?? 0);
$city = trim((string)($_GET['city'] ?? ''));
$event_date = trim((string)($_GET['date'] ?? ''));
$featured = isset($_GET['featured']) && $_GET['featured'] === '1';
$sort = $_GET['sort'] ?? 'upcoming';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 9;
$offset = ($page - 1) * $per_page;

$cat_res = mysqli_query($conn, "SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC");
$categories = [];
while ($row = mysqli_fetch_assoc($cat_res)) {
    $categories[] = $row;
}

$city_res = mysqli_query($conn, "SELECT DISTINCT city FROM events WHERE status = 'published' AND event_date >= CURDATE() ORDER BY city ASC");
$cities = [];
while ($row = mysqli_fetch_assoc($city_res)) {
    $cities[] = $row['city'];
}

$where = ["e.status = 'published'", "e.event_date >= CURDATE()"];
$types = '';
$params = [];

if ($search !== '') {
    $where[] = "(e.title LIKE ? OR e.venue LIKE ? OR e.city LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($category_id > 0) {
    $where[] = "e.category_id = ?";
    $types .= 'i';
    $params[] = $category_id;
}

if ($city !== '') {
    $where[] = "e.city = ?";
    $types .= 's';
    $params[] = $city;
}

if ($event_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $event_date)) {
    $where[] = "e.event_date = ?";
    $types .= 's';
    $params[] = $event_date;
}

if ($featured) {
    $where[] = "e.featured = 1";
}

$where_sql = implode(' AND ', $where);

$order_sql = "e.event_date ASC, e.start_time ASC";
if ($sort === 'newest') {
    $order_sql = "e.created_at DESC";
} elseif ($sort === 'price_low') {
    $order_sql = "min_price ASC, e.event_date ASC";
} elseif ($sort === 'price_high') {
    $order_sql = "min_price DESC, e.event_date ASC";
}

$count_sql = "SELECT COUNT(*) AS total FROM events e WHERE $where_sql";
$cstmt = mysqli_prepare($conn, $count_sql);
if ($types !== '') {
    mysqli_stmt_bind_param($cstmt, $types, ...$params);
}
mysqli_stmt_execute($cstmt);
$total_events = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($cstmt))['total'] ?? 0);
mysqli_stmt_close($cstmt);

$total_pages = max(1, (int)ceil($total_events / $per_page));
if ($page > $total_pages) {
    $page = $total_pages;
    $offset = ($page - 1) * $per_page;
}

$list_sql = "
    SELECT e.*, c.name AS category_name,
           (SELECT MIN(t.price) FROM event_tickets t WHERE t.event_id = e.id AND t.status = 'active') AS min_price
    FROM events e
    LEFT JOIN categories c ON c.id = e.category_id
    WHERE $where_sql
    ORDER BY $order_sql
    LIMIT ? OFFSET ?
";
$lstmt = mysqli_prepare($conn, $list_sql);
$list_types = $types . 'ii';
$list_params = array_merge($params, [$per_page, $offset]);
mysqli_stmt_bind_param($lstmt, $list_types, ...$list_params);
mysqli_stmt_execute($lstmt);
$lres = mysqli_stmt_get_result($lstmt);
$events = [];
while ($row = mysqli_fetch_assoc($lres)) {
    $events[] = $row;
}
mysqli_stmt_close($lstmt);

function build_events_query($overrides = [])
{
    $query = $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === '' || $v === null) {
            unset($query[$k]);
        } else {
            $query[$k] = $v;
        }
    }
    return 'events.php' . (!empty($query) ? '?' . http_build_query($query) : '');
}
?>

<section class="ev-page-banner">
    <div class="container">
        <div class="ev-eyebrow"><i class="fa-solid fa-calendar-days"></i> Discover</div>
        <h1 class="display-6 fw-bold mb-2"><?php echo $featured ? 'Featured Events' : 'Explore Upcoming Events'; ?></h1>
        <p class="text-muted-ev mb-0">Filter by category, city, or date to find the right experience.</p>
    </div>
</section>

<section class="ev-section">
    <div class="container">
        <form method="GET" action="events.php" class="ev-card-static p-4 mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-lg-3 col-md-6">
                    <label class="ev-label small"><i class="fa-solid fa-magnifying-glass text-accent me-1"></i> Search</label>
                    <input type="text" name="q" class="form-control ev-input" placeholder="Event title, venue, city" value="<?php echo e($search); ?>">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="ev-label small"><i class="fa-solid fa-layer-group text-accent me-1"></i> Category</label>
                    <select name="category" class="form-select ev-input">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo (int)$cat['id']; ?>" <?php echo $category_id === (int)$cat['id'] ? 'selected' : ''; ?>>
                                <?php echo e($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="ev-label small"><i class="fa-solid fa-location-dot text-accent me-1"></i> City</label>
                    <select name="city" class="form-select ev-input">
                        <option value="">All Cities</option>
                        <?php foreach ($cities as $c): ?>
                            <option value="<?php echo e($c); ?>" <?php echo $city === $c ? 'selected' : ''; ?>>
                                <?php echo e($c); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="ev-label small"><i class="fa-solid fa-calendar-day text-accent me-1"></i> Date</label>
                    <input type="date" name="date" class="form-control ev-input" value="<?php echo e($event_date); ?>">
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="ev-label small"><i class="fa-solid fa-arrow-down-wide-short text-accent me-1"></i> Sort By</label>
                    <select name="sort" class="form-select ev-input">
                        <option value="upcoming" <?php echo $sort === 'upcoming' ? 'selected' : ''; ?>>Upcoming First</option>
                        <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>Newest Added</option>
                        <option value="price_low" <?php echo $sort === 'price_low' ? 'selected' : ''; ?>>Price: Low to High</option>
                        <option value="price_high" <?php echo $sort === 'price_high' ? 'selected' : ''; ?>>Price: High to Low</option>
                    </select>
                </div>
                <div class="col-lg-1 col-md-12">
                    <button type="submit" class="btn-ev-primary w-100" style="padding: 11px 12px;" title="Apply Filters">
                        <i class="fa-solid fa-filter"></i>
                    </button>
                </div>
            </div>
            <?php if ($featured): ?>
                <input type="hidden" name="featured" value="1">
            <?php endif; ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 pt-3 border-top gap-2" style="border-color: var(--border) !important;">
                <span class="text-muted-ev small">
                    Showing <strong class="text-light"><?php echo count($events); ?></strong> of <strong class="text-light"><?php echo $total_events; ?></strong> event<?php echo $total_events === 1 ? '' : 's'; ?>
                </span>
                <div class="d-flex gap-2">
                    <?php if ($featured): ?>
                        <a href="<?php echo e(build_events_query(['featured' => '', 'page' => 1])); ?>" class="btn-ev-outline py-1 px-3 small">
                            <i class="fa-solid fa-list"></i> Show All
                        </a>
                    <?php else: ?>
                        <a href="<?php echo e(build_events_query(['featured' => '1', 'page' => 1])); ?>" class="btn-ev-outline py-1 px-3 small">
                            <i class="fa-solid fa-star"></i> Featured Only
                        </a>
                    <?php endif; ?>
                    <a href="events.php" class="btn-ev-outline py-1 px-3 small">
                        <i class="fa-solid fa-xmark"></i> Clear Filters
                    </a>
                </div>
            </div>
        </form>

        <?php if (!empty($events)): ?>
            <div class="row g-4">
                <?php foreach ($events as $ev): ?>
                    <div class="col-lg-4 col-md-6">
                        <div class="ev-card d-flex flex-column">
                            <div class="ev-event-img-wrap">
                                <img src="<?php echo e(image_url($ev['banner'], 'events/default.jpg')); ?>" alt="<?php echo e($ev['title']); ?>">
                                <?php if (!empty($ev['category_name'])): ?>
                                    <span class="ev-cat-pill"><?php echo e($ev['category_name']); ?></span>
                                <?php endif; ?>
                                <?php if ((int)$ev['featured'] === 1): ?>
                                    <span class="ev-featured-pill"><i class="fa-solid fa-star me-1"></i>Featured</span>
                                <?php endif; ?>
                            </div>
                            <div class="ev-event-body flex-grow-1">
                                <h2 class="ev-event-title"><?php echo e($ev['title']); ?></h2>
                                <div class="ev-event-meta">
                                    <i class="fa-solid fa-calendar-days"></i>
                                    <span><?php echo e(format_event_date($ev['event_date'])); ?> &bull; <?php echo e(format_event_time($ev['start_time'])); ?></span>
                                </div>
                                <div class="ev-event-meta">
                                    <i class="fa-solid fa-location-dot"></i>
                                    <span class="text-truncate"><?php echo e($ev['venue']); ?>, <?php echo e($ev['city']); ?></span>
                                </div>
                                <div class="ev-event-footer">
                                    <div>
                                        <span class="ev-price-label">Starting from</span>
                                        <span class="ev-price-value"><?php echo $ev['min_price'] !== null ? e(money($ev['min_price'])) : 'TBA'; ?></span>
                                    </div>
                                    <a href="event_details.php?id=<?php echo (int)$ev['id']; ?>" class="btn-ev-primary py-2 px-3 small">
                                        View Details
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($total_pages > 1): ?>
                <nav class="mt-5" aria-label="Events pagination">
                    <ul class="pagination ev-pagination justify-content-center">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo e(build_events_query(['page' => max(1, $page - 1)])); ?>">
                                <i class="fa-solid fa-chevron-left"></i>
                            </a>
                        </li>
                        <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                            <li class="page-item <?php echo $p === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo e(build_events_query(['page' => $p])); ?>"><?php echo $p; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo e(build_events_query(['page' => min($total_pages, $page + 1)])); ?>">
                                <i class="fa-solid fa-chevron-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <div class="ev-empty-state">
                <i class="fa-solid fa-magnifying-glass"></i>
                <h2 class="h5">No matching events found</h2>
                <p class="text-muted-ev mb-3">Try clearing your filters or searching with different keywords.</p>
                <a href="events.php" class="btn-ev-primary"><i class="fa-solid fa-rotate-left"></i> Reset Filters</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php include('footer.php'); ?>
