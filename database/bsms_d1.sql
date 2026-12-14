-- Bakery Shop Management System Database Dump
-- Cloudflare D1 (SQLite) Compatible Schema & Seed Data

PRAGMA foreign_keys = OFF;

-- --------------------------------------------------------
-- Table structure for table `category_list`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `category_list` (
  `category_id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `name` TEXT NOT NULL,
  `description` TEXT NOT NULL,
  `status` INTEGER NOT NULL DEFAULT 1,
  `delete_flag` INTEGER NOT NULL DEFAULT 0,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_updated` DATETIME DEFAULT NULL
);

INSERT INTO `category_list` (`category_id`, `name`, `description`, `status`, `delete_flag`, `date_created`, `date_updated`) VALUES
(1, 'Sample 101', 'This is a sample Category 101', 1, 0, '2022-02-14 09:16:23', '2022-02-14 09:18:40'),
(2, 'Sample 102', 'This is a sample Category 102', 1, 0, '2022-02-14 09:19:04', NULL),
(3, 'Sample 103', 'This is a sample Category 103', 1, 0, '2022-02-14 09:19:11', NULL),
(4, 'Sample 104', 'This is a sample Category 104', 1, 0, '2022-02-14 09:19:18', NULL),
(5, 'Sample 105', 'This is a sample Category 105', 1, 0, '2022-02-14 09:19:24', NULL),
(6, 'Sample 106', 'This is a sample Category 106', 1, 0, '2022-02-14 09:19:30', NULL),
(7, 'Sample 107', 'This is a sample Category 107', 1, 0, '2022-02-14 09:19:37', NULL),
(8, 'Sample 108', 'This is a sample Category 108', 1, 0, '2022-02-14 09:19:43', NULL),
(9, 'Sample 109', 'This is a sample Category 109', 1, 0, '2022-02-14 09:19:49', NULL),
(10, 'Sample 110', 'This is a sample Category 110', 1, 0, '2022-02-14 09:19:55', NULL),
(11, 'Sample 111', 'This is a sample Category 111', 0, 1, '2022-02-14 09:20:11', '2022-02-14 09:23:14')
ON CONFLICT(`category_id`) DO UPDATE SET `name` = excluded.`name`;

-- --------------------------------------------------------
-- Table structure for table `product_list`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_list` (
  `product_id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `product_code` TEXT NOT NULL,
  `category_id` INTEGER NOT NULL,
  `name` TEXT NOT NULL,
  `description` TEXT NOT NULL,
  `price` REAL NOT NULL DEFAULT 0,
  `alert_restock` REAL NOT NULL DEFAULT 0,
  `status` INTEGER NOT NULL DEFAULT 1,
  `delete_flag` INTEGER NOT NULL DEFAULT 0,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_updated` DATETIME DEFAULT NULL,
  FOREIGN KEY (`category_id`) REFERENCES `category_list` (`category_id`) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS `idx_product_category_id` ON `product_list` (`category_id`);

INSERT INTO `product_list` (`product_id`, `product_code`, `category_id`, `name`, `description`, `price`, `alert_restock`, `status`, `delete_flag`, `date_created`, `date_updated`) VALUES
(1, '23141506', 1, 'Product 101', 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.', 10, 20, 1, 0, '2022-02-14 09:42:00', '2022-02-14 11:52:16'),
(2, '123456', 2, 'Product 102', 'Cras eget maximus nunc, id hendrerit dui. Donec auctor mauris ac augue aliquam gravida vel sit amet libero. Proin tempor eu augue id aliquet.', 15, 20, 1, 0, '2022-02-14 09:42:00', '2022-02-14 11:52:23'),
(3, '231415', 2, 'Product 103', 'Vivamus commodo purus a dolor pretium interdum. Pellentesque bibendum lacus sed tortor mollis varius. Etiam sed odio felis. Nam nec erat eu metus feugiat aliquam. Aenean id semper ex. Nulla nec euismod tellus. Maecenas pellentesque ipsum sit amet augue scelerisque ultrices.', 45, 50, 1, 0, '2022-02-14 09:42:00', '2022-02-14 11:52:32'),
(4, '123654789', 3, 'Product 104', 'Sed sit amet pharetra metus, sed posuere nibh. Nam at sapien enim. Pellentesque pretium scelerisque turpis, in rhoncus sapien tempor sed.', 20, 30, 1, 0, '2022-02-14 09:42:00', '2022-02-14 11:52:43'),
(5, '987545', 3, 'Product 105', 'Curabitur imperdiet cursus auctor. Donec tristique nulla non porta lobortis. Nulla malesuada sapien lacus, nec rhoncus leo porta vitae. Pellentesque semper rhoncus tellus a pulvinar. Morbi nec tortor ut lorem laoreet vulputate', 50, 30, 1, 0, '2022-02-14 09:46:59', '2022-02-14 11:52:50'),
(6, '5489879', 6, 'Product 105', 'Fusce dui augue, porttitor at est a, commodo lacinia mauris. Etiam quis nulla maximus, fermentum tortor quis, suscipit neque. Curabitur leo ligula, tristique eu placerat sit amet, euismod non ligula.', 50, 0, 1, 1, '2022-02-14 09:47:22', '2022-02-14 09:48:32')
ON CONFLICT(`product_id`) DO UPDATE SET `name` = excluded.`name`;

-- --------------------------------------------------------
-- Table structure for table `stock_list`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `stock_list` (
  `stock_id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `product_id` INTEGER NOT NULL,
  `quantity` REAL NOT NULL DEFAULT 0,
  `expiry_date` DATETIME NOT NULL,
  `date_added` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`product_id`) REFERENCES `product_list` (`product_id`) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS `idx_stock_product_id` ON `stock_list` (`product_id`);

INSERT INTO `stock_list` (`stock_id`, `product_id`, `quantity`, `expiry_date`, `date_added`) VALUES
(1, 1, 20, '2022-02-17 00:00:00', '2022-02-14 02:04:29'),
(2, 2, 200, '2022-02-18 00:00:00', '2022-02-14 02:05:18'),
(3, 3, 350, '2022-02-18 00:00:00', '2022-02-14 02:05:33'),
(4, 4, 500, '2022-02-25 00:00:00', '2022-02-14 02:05:45'),
(5, 5, 100, '2022-02-18 00:00:00', '2022-02-14 02:06:48')
ON CONFLICT(`stock_id`) DO UPDATE SET `quantity` = excluded.`quantity`;

-- --------------------------------------------------------
-- Table structure for table `user_list`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_list` (
  `user_id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `fullname` TEXT NOT NULL,
  `username` TEXT NOT NULL UNIQUE,
  `password` TEXT NOT NULL,
  `type` INTEGER NOT NULL DEFAULT 1,
  `status` INTEGER NOT NULL DEFAULT 1,
  `date_created` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO `user_list` (`user_id`, `fullname`, `username`, `password`, `type`, `status`, `date_created`) VALUES
(1, 'Administrator', 'admin', '0192023a7bbd73250516f069df18b500', 1, 1, '2022-02-14 00:44:30'),
(2, 'Claire Blake', 'cblake', 'cd74fae0a3adf459f73bbf187607ccea', 0, 1, '2022-02-14 02:29:23'),
(3, 'Mark Cooper', 'mcooper', '0c4635c5af0f173c26b0d85b6c9b398b', 1, 1, '2022-02-14 02:29:58')
ON CONFLICT(`user_id`) DO UPDATE SET `password` = excluded.`password`;

-- --------------------------------------------------------
-- Table structure for table `transaction_list`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transaction_list` (
  `transaction_id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `receipt_no` TEXT NOT NULL,
  `total` REAL NOT NULL DEFAULT 0,
  `tendered_amount` REAL NOT NULL DEFAULT 0,
  `change` REAL NOT NULL DEFAULT 0,
  `user_id` INTEGER DEFAULT 1,
  `date_added` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `user_list` (`user_id`) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS `idx_transaction_user_id` ON `transaction_list` (`user_id`);

INSERT INTO `transaction_list` (`transaction_id`, `receipt_no`, `total`, `tendered_amount`, `change`, `user_id`, `date_added`) VALUES
(1, '1644804759', 205, 300, 95, 1, '2022-02-14 02:12:39'),
(2, '1644804881', 1000, 1000, 0, 1, '2022-02-14 02:14:41'),
(4, '1644806318', 125, 150, 25, NULL, '2022-02-14 02:38:38'),
(5, '1644807473', 85, 100, 15, 2, '2022-02-14 02:57:53')
ON CONFLICT(`transaction_id`) DO UPDATE SET `receipt_no` = excluded.`receipt_no`;

-- --------------------------------------------------------
-- Table structure for table `transaction_items`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transaction_items` (
  `item_id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `transaction_id` INTEGER NOT NULL,
  `product_id` INTEGER NOT NULL,
  `quantity` REAL NOT NULL DEFAULT 0,
  `price` REAL NOT NULL DEFAULT 0,
  `date_added` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`product_id`) REFERENCES `product_list` (`product_id`) ON DELETE CASCADE,
  FOREIGN KEY (`transaction_id`) REFERENCES `transaction_list` (`transaction_id`) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS `idx_transaction_items_product_id` ON `transaction_items` (`product_id`);
CREATE INDEX IF NOT EXISTS `idx_transaction_items_transaction_id` ON `transaction_items` (`transaction_id`);

INSERT INTO `transaction_items` (`item_id`, `transaction_id`, `product_id`, `quantity`, `price`, `date_added`) VALUES
(1, 1, 1, 4, 10, '2022-02-14 02:12:39'),
(2, 1, 2, 2, 15, '2022-02-14 02:12:39'),
(3, 1, 4, 2, 20, '2022-02-14 02:12:39'),
(4, 1, 3, 1, 45, '2022-02-14 02:12:39'),
(5, 1, 5, 1, 50, '2022-02-14 02:12:39'),
(6, 2, 5, 20, 50, '2022-02-14 02:14:41'),
(7, 4, 3, 1, 45, '2022-02-14 02:38:38'),
(8, 4, 5, 1, 50, '2022-02-14 02:38:38'),
(9, 4, 2, 2, 15, '2022-02-14 02:38:38'),
(10, 5, 2, 1, 15, '2022-02-14 02:57:53'),
(11, 5, 5, 1, 50, '2022-02-14 02:57:53'),
(12, 5, 1, 2, 10, '2022-02-14 02:57:53')
ON CONFLICT(`item_id`) DO UPDATE SET `quantity` = excluded.`quantity`;

PRAGMA foreign_keys = ON;
