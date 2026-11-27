-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 26, 2026 at 12:03 PM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.3.37

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ecoquest_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `badges`
--

CREATE TABLE `badges` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(100) DEFAULT 'bi-award',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `badges`
--

INSERT INTO `badges` (`id`, `name`, `description`, `icon`, `created_at`) VALUES
(1, 'Eco Explorer', 'Welcome to EcoQuest! Start your green journey.', 'bi-stars', '2026-11-23 15:04:11'),
(2, 'Green Warrior', 'Earn 100 EcoPoints through environmental activities.', 'bi-shield-check', '2026-11-23 15:04:11'),
(3, 'Planet Protector', 'Earn 500 EcoPoints and protect our planet.', 'bi-globe', '2026-11-23 15:04:11');

-- --------------------------------------------------------

--
-- Table structure for table `courses`
--

CREATE TABLE `courses` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(180) NOT NULL,
  `category` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(100) DEFAULT 'bi-book',
  `difficulty` varchar(50) DEFAULT 'Beginner',
  `xp_reward` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `courses`
--

INSERT INTO `courses` (`id`, `title`, `category`, `description`, `icon`, `difficulty`, `xp_reward`, `is_active`, `created_at`) VALUES
(1, 'Introduction to Environment', 'Environment', 'Understand ecosystems, biodiversity and environmental protection.', 'bi-globe', 'Beginner', 100, 1, '2026-11-23 15:15:43'),
(2, 'Waste Management and Recycling', 'Recycling', 'Learn waste segregation, recycling and responsible disposal.', 'bi-recycle', 'Beginner', 120, 1, '2026-11-23 15:15:43'),
(3, 'Water and Energy Conservation', 'Conservation', 'Discover practical methods to conserve water and energy.', 'bi-droplet', 'Intermediate', 150, 1, '2026-11-23 15:15:43');

-- --------------------------------------------------------

--
-- Table structure for table `ecoquest_arcade_scores`
--

CREATE TABLE `ecoquest_arcade_scores` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `game_key` varchar(40) NOT NULL,
  `score` int(11) NOT NULL DEFAULT 0,
  `level_reached` int(11) NOT NULL DEFAULT 1,
  `duration_seconds` int(11) NOT NULL DEFAULT 1,
  `xp_earned` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `eco_impact_logs`
--

CREATE TABLE `eco_impact_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `action_type` enum('tree_planted','waste_recycled','water_saved','energy_saved','cleanup') NOT NULL,
  `quantity` decimal(12,2) NOT NULL,
  `verified` tinyint(1) NOT NULL DEFAULT 0,
  `description` text DEFAULT NULL,
  `activity_date` date NOT NULL,
  `verification_status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `proof_image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eco_impact_logs`
--

INSERT INTO `eco_impact_logs` (`id`, `user_id`, `action_type`, `quantity`, `verified`, `description`, `activity_date`, `verification_status`, `proof_image`, `created_at`) VALUES
(1, 1, 'tree_planted', 10.00, 1, 'planted trees making improvement in the envoirnment', '2026-11-23', 'verified', 'uploads/eco_impact/02c7e5cda1d6cd91faec620ac30b088e.jpg', '2026-11-23 15:18:14');

-- --------------------------------------------------------

--
-- Table structure for table `eco_teacher_announcements`
--

CREATE TABLE `eco_teacher_announcements` (
  `id` int(10) UNSIGNED NOT NULL,
  `teacher_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(180) NOT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eco_teacher_announcements`
--

INSERT INTO `eco_teacher_announcements` (`id`, `teacher_id`, `title`, `message`, `created_at`) VALUES
(1, 3, 'world envionmenatl day', 'help to improve our nature and protect environment', '2026-11-23 16:01:48');

-- --------------------------------------------------------

--
-- Table structure for table `eco_teacher_missions`
--

CREATE TABLE `eco_teacher_missions` (
  `id` int(10) UNSIGNED NOT NULL,
  `teacher_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(180) NOT NULL,
  `description` text NOT NULL,
  `category` varchar(80) NOT NULL,
  `xp_reward` int(10) UNSIGNED NOT NULL DEFAULT 20,
  `due_date` date DEFAULT NULL,
  `status` enum('active','closed') NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eco_teacher_missions`
--

INSERT INTO `eco_teacher_missions` (`id`, `teacher_id`, `title`, `description`, `category`, `xp_reward`, `due_date`, `status`, `created_at`) VALUES
(1, 3, 'plastic free campus day', 'avoid the single use of plastic', 'Waste Management', 20, '2026-11-23', 'active', '2026-11-23 16:01:06');

-- --------------------------------------------------------

--
-- Table structure for table `eco_teacher_mission_progress`
--

CREATE TABLE `eco_teacher_mission_progress` (
  `id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED NOT NULL,
  `mission_id` int(10) UNSIGNED NOT NULL,
  `status` enum('started','completed') NOT NULL DEFAULT 'started',
  `points_awarded` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `submission_note` text DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `eco_teacher_questions`
--

CREATE TABLE `eco_teacher_questions` (
  `id` int(10) UNSIGNED NOT NULL,
  `quiz_id` int(10) UNSIGNED NOT NULL,
  `question_text` text NOT NULL,
  `option_a` varchar(500) NOT NULL,
  `option_b` varchar(500) NOT NULL,
  `option_c` varchar(500) NOT NULL,
  `option_d` varchar(500) NOT NULL,
  `correct_option` enum('A','B','C','D') NOT NULL,
  `points` int(10) UNSIGNED NOT NULL DEFAULT 10,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eco_teacher_questions`
--

INSERT INTO `eco_teacher_questions` (`id`, `quiz_id`, `question_text`, `option_a`, `option_b`, `option_c`, `option_d`, `correct_option`, `points`, `created_at`) VALUES
(1, 1, 'which is the renewable energy source?', 'solar energy', 'coal', 'petroleam', 'Natural gas', 'A', 10, '2026-11-23 15:49:51'),
(2, 1, 'how can we save water?', 'Wasting', 'Reusing', 'Leaking', 'Polluting', 'B', 10, '2026-11-23 15:54:57'),
(3, 1, 'how can we save water?', 'Wasting', 'Reusing', 'Leaking', 'Polluting', 'B', 10, '2026-11-23 15:55:37'),
(4, 2, 'how can we save water?', 'Wasting', 'Reusing', 'Leaking', 'Polluting', 'B', 10, '2026-11-23 15:56:25');

-- --------------------------------------------------------

--
-- Table structure for table `eco_teacher_quizzes`
--

CREATE TABLE `eco_teacher_quizzes` (
  `id` int(10) UNSIGNED NOT NULL,
  `teacher_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(180) NOT NULL,
  `description` text DEFAULT NULL,
  `topic` varchar(100) NOT NULL,
  `status` enum('draft','published') NOT NULL DEFAULT 'draft',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eco_teacher_quizzes`
--

INSERT INTO `eco_teacher_quizzes` (`id`, `teacher_id`, `title`, `description`, `topic`, `status`, `created_at`) VALUES
(1, 3, 'biodiversity', 'renewable energy is the sustainable energy that helps our nature', 'Renewable Energy', 'published', '2026-11-23 15:45:56'),
(2, 3, 'ecosystem Quiz', 'student will learn about the ecosystem', 'Water Conservation', 'draft', '2026-11-23 15:53:10');

-- --------------------------------------------------------

--
-- Table structure for table `eco_teacher_quiz_attempts`
--

CREATE TABLE `eco_teacher_quiz_attempts` (
  `id` int(10) UNSIGNED NOT NULL,
  `quiz_id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED NOT NULL,
  `score` int(11) NOT NULL DEFAULT 0,
  `total_questions` int(11) NOT NULL DEFAULT 0,
  `submitted_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eco_teacher_quiz_attempts`
--

INSERT INTO `eco_teacher_quiz_attempts` (`id`, `quiz_id`, `student_id`, `score`, `total_questions`, `submitted_at`) VALUES
(1, 1, 1, 3, 3, '2026-11-23 15:57:38');

-- --------------------------------------------------------

--
-- Table structure for table `learning_progress`
--

CREATE TABLE `learning_progress` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `progress_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `completed` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `learning_progress`
--

INSERT INTO `learning_progress` (`id`, `user_id`, `course_id`, `progress_percent`, `completed`, `updated_at`) VALUES
(1, 1, 1, 100.00, 1, '2026-11-23 15:16:42');

-- --------------------------------------------------------

--
-- Table structure for table `lessons`
--

CREATE TABLE `lessons` (
  `id` int(10) UNSIGNED NOT NULL,
  `course_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(180) NOT NULL,
  `content` longtext DEFAULT NULL,
  `lesson_order` int(11) NOT NULL DEFAULT 1,
  `xp_reward` int(10) UNSIGNED NOT NULL DEFAULT 10,
  `quiz_question` text DEFAULT NULL,
  `option_a` varchar(500) NOT NULL,
  `option_b` varchar(500) NOT NULL,
  `option_c` varchar(500) NOT NULL,
  `option_d` varchar(500) NOT NULL,
  `correct_option` enum('A','B','C','D') NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `lessons`
--

INSERT INTO `lessons` (`id`, `course_id`, `title`, `content`, `lesson_order`, `xp_reward`, `quiz_question`, `option_a`, `option_b`, `option_c`, `option_d`, `correct_option`, `created_at`) VALUES
(1, 1, 'What is the Environment?', 'The environment includes all living and non-living things around us. It includes air, water, land, plants, animals and humans. A healthy environment is essential for life. We should protect nature by reducing pollution, planting trees and using natural resources responsibly.', 1, 10, 'Which of the following is a part of the natural environment?', 'Plastic bottle', 'Air', 'Mobile phone', 'Computer', 'B', '2026-11-23 15:15:43'),
(2, 1, 'Biodiversity and Ecosystems', 'Biodiversity means the variety of living organisms found on Earth. An ecosystem is a community of plants, animals and microorganisms interacting with their surroundings. Forests, rivers, oceans and grasslands are examples of ecosystems. Protecting biodiversity maintains ecological balance.', 2, 10, 'What does biodiversity mean?', 'Variety of living organisms', 'Only water resources', 'Only buildings', 'Air pollution', 'A', '2026-11-23 15:15:43'),
(3, 2, 'Understanding Waste Management', 'Waste management is the process of collecting, separating, treating and disposing of waste safely. Waste should be separated into wet waste, dry waste and hazardous waste. Proper waste management keeps our surroundings clean and reduces pollution.', 1, 10, 'Which waste is generally biodegradable?', 'Plastic wrapper', 'Vegetable peels', 'Glass bottle', 'Metal can', 'B', '2026-11-23 15:15:43'),
(4, 2, 'The 3Rs: Reduce, Reuse and Recycle', 'The 3Rs help us reduce waste. Reduce means using fewer resources. Reuse means using an item again instead of throwing it away. Recycle means processing waste materials to make new products. Following the 3Rs helps conserve natural resources.', 2, 10, 'What does Reuse mean?', 'Burning waste', 'Using an item again', 'Throwing everything away', 'Wasting resources', 'B', '2026-11-23 15:15:43'),
(5, 3, 'Importance of Water Conservation', 'Water is essential for humans, plants and animals. Water conservation means using water carefully and avoiding unnecessary wastage. We can save water by closing taps, repairing leaks, collecting rainwater and reusing suitable water for gardening.', 1, 10, 'Which action helps conserve water?', 'Keeping taps open', 'Ignoring leaking pipes', 'Turning off taps when not needed', 'Washing vehicles with running water', 'C', '2026-11-23 15:15:43'),
(6, 3, 'Energy Conservation and Renewable Energy', 'Energy conservation means reducing unnecessary energy use. Switching off unused lights and fans and choosing energy-efficient appliances can save electricity. Renewable energy comes from naturally replenished sources such as sunlight, wind and flowing water.', 2, 10, 'Which is a renewable energy source?', 'Coal', 'Petrol', 'Solar energy', 'Diesel', 'C', '2026-11-23 15:15:43');

-- --------------------------------------------------------

--
-- Table structure for table `lesson_progress`
--

CREATE TABLE `lesson_progress` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `lesson_id` int(10) UNSIGNED NOT NULL,
  `completed_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `lesson_progress`
--

INSERT INTO `lesson_progress` (`id`, `user_id`, `lesson_id`, `completed_at`) VALUES
(1, 1, 1, '2026-11-23 15:16:34'),
(2, 1, 2, '2026-11-23 15:16:42');

-- --------------------------------------------------------

--
-- Table structure for table `missions`
--

CREATE TABLE `missions` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(180) NOT NULL,
  `description` text NOT NULL,
  `category` varchar(100) NOT NULL,
  `icon` varchar(100) DEFAULT 'bi-tree',
  `difficulty` varchar(50) DEFAULT 'Easy',
  `xp_reward` int(10) UNSIGNED NOT NULL DEFAULT 20,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `missions`
--

INSERT INTO `missions` (`id`, `title`, `description`, `category`, `icon`, `difficulty`, `xp_reward`, `is_active`, `created_at`) VALUES
(1, 'Plant a Tree', 'Plant a tree and help improve your local environment.', 'Nature', 'bi-tree', 'Easy', 20, 1, '2026-11-23 15:10:24'),
(2, 'Plastic-Free Day', 'Avoid single-use plastic products for one full day.', 'Recycling', 'bi-recycle', 'Easy', 25, 1, '2026-11-23 15:10:24'),
(3, 'Save Water Challenge', 'Practice water-saving habits at home for one day.', 'Conservation', 'bi-droplet', 'Easy', 20, 1, '2026-11-23 15:10:24'),
(4, 'Clean Your Surroundings', 'Spend 20 minutes cleaning your home, classroom or nearby public area. Dispose of collected waste responsibly.', 'Cleanliness', 'bi-stars', 'Easy', 30, 1, '2026-11-23 15:12:55'),
(5, 'Switch Off to Save Energy', 'Switch off unnecessary lights, fans and electrical appliances whenever they are not in use for one full day.', 'Energy Conservation', 'bi-lightbulb', 'Easy', 25, 1, '2026-11-23 15:12:55'),
(6, 'Carry a Reusable Water Bottle', 'Carry a reusable water bottle instead of buying single-use plastic bottles. Help reduce plastic waste.', 'Plastic Reduction', 'bi-cup', 'Easy', 20, 1, '2026-11-23 15:12:55');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(180) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `is_read`, `created_at`) VALUES
(1, 1, 'Mission completed!', 'Plant a Tree completed. You earned 20 XP.', 0, '2026-11-23 15:11:34'),
(2, 1, 'Quiz completed!', 'You scored 9/12 in Green Planet Challenge and earned 90 XP.', 0, '2026-11-23 15:21:23'),
(3, 1, 'Quiz completed!', 'You scored 3/3 in biodiversity and earned 30 XP.', 0, '2026-11-23 15:57:38');

-- --------------------------------------------------------

--
-- Table structure for table `quiz_attempts`
--

CREATE TABLE `quiz_attempts` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `quiz_title` varchar(180) NOT NULL,
  `score` int(11) NOT NULL DEFAULT 0,
  `total_questions` int(11) NOT NULL DEFAULT 0,
  `xp_earned` int(11) NOT NULL DEFAULT 0,
  `attempted_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `quiz_attempts`
--

INSERT INTO `quiz_attempts` (`id`, `user_id`, `quiz_title`, `score`, `total_questions`, `xp_earned`, `attempted_at`) VALUES
(1, 1, 'Green Planet Challenge', 9, 12, 90, '2026-11-23 15:21:23');

-- --------------------------------------------------------

--
-- Table structure for table `student_badges`
--

CREATE TABLE `student_badges` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `badge_id` int(10) UNSIGNED NOT NULL,
  `earned_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `student_badges`
--

INSERT INTO `student_badges` (`id`, `user_id`, `badge_id`, `earned_at`) VALUES
(2, 1, 1, '2026-11-23 15:04:54'),
(3, 2, 1, '2026-11-23 15:06:39'),
(4, 1, 2, '2026-11-23 15:18:40');

-- --------------------------------------------------------

--
-- Table structure for table `student_missions`
--

CREATE TABLE `student_missions` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `mission_id` int(10) UNSIGNED NOT NULL,
  `status` enum('started','completed') NOT NULL DEFAULT 'started',
  `points_awarded` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `submission_note` text DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `student_missions`
--

INSERT INTO `student_missions` (`id`, `user_id`, `mission_id`, `status`, `points_awarded`, `submission_note`, `started_at`, `completed_at`) VALUES
(1, 1, 1, 'completed', 20, 'planted trees with the enh=joyemnts afnsd help to improve the local environamnesmt', '2026-11-23 15:10:45', '2026-11-23 20:41:34');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('student','teacher','admin') NOT NULL DEFAULT 'student',
  `total_xp` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `level` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `username`, `email`, `password_hash`, `role`, `total_xp`, `level`, `created_at`, `updated_at`) VALUES
(1, 'Amruta Mangesh Patil', 'Amruta2307', 'amruta837077@gmail.com', '$2y$10$.ogksXj1rKE5ebnucBuMEe/mYnkCLL7GOkNZPAZy4TjMqMb5.Jz3u', 'student', 260, 3, '2026-11-23 15:02:20', '2026-11-23 15:57:38'),
(2, 'tanushree shinde', 'tanushree1234', 'tanushree123@gmail.com', '$2y$10$sWBfiqjAzTFAX0iJMnmwtOIDPFprUFBVE0Tj6wOeM1dZjdqaYAMl.', 'student', 0, 1, '2026-11-23 15:06:39', '2026-11-23 15:06:39'),
(3, 'EcoQuest Teacher', 'teachera123', 'teacher123@gmail.com', '$2y$12$KAwIjLr9D3iR3pBKz5jdSeS8B0RuuQ0hUOVcvJzrpT90pAtRV2RaC', 'teacher', 0, 1, '2026-11-23 15:26:16', '2026-11-23 15:26:16'),
(4, 'EcoQuest Admin', 'admina123', 'admina123@gmail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.', 'admin', 0, 1, '2026-11-23 15:43:43', '2026-11-23 15:43:43'),
(5, 'EcoQuest Administrator', 'admin123', 'admin123@gmail.com', '$2y$10$yDPOEjvNYnWEE0rnmEbsEOcTOXb35WqLOp6bd5cR608Gevo/xA/XG', 'admin', 0, 1, '2026-11-23 17:00:30', '2026-11-23 17:13:26');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `badges`
--
ALTER TABLE `badges`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `courses`
--
ALTER TABLE `courses`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `ecoquest_arcade_scores`
--
ALTER TABLE `ecoquest_arcade_scores`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_arcade_user` (`user_id`),
  ADD KEY `idx_arcade_score` (`score`),
  ADD KEY `idx_arcade_game` (`game_key`);

--
-- Indexes for table `eco_impact_logs`
--
ALTER TABLE `eco_impact_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_impact_user` (`user_id`),
  ADD KEY `idx_impact_action` (`action_type`),
  ADD KEY `idx_impact_status` (`verification_status`),
  ADD KEY `idx_impact_date` (`activity_date`);

--
-- Indexes for table `eco_teacher_announcements`
--
ALTER TABLE `eco_teacher_announcements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_teacher_announcement_owner` (`teacher_id`);

--
-- Indexes for table `eco_teacher_missions`
--
ALTER TABLE `eco_teacher_missions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_teacher_mission_owner` (`teacher_id`);

--
-- Indexes for table `eco_teacher_mission_progress`
--
ALTER TABLE `eco_teacher_mission_progress`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_teacher_mission` (`student_id`,`mission_id`),
  ADD KEY `idx_teacher_mission_progress` (`mission_id`);

--
-- Indexes for table `eco_teacher_questions`
--
ALTER TABLE `eco_teacher_questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_teacher_question_quiz` (`quiz_id`);

--
-- Indexes for table `eco_teacher_quizzes`
--
ALTER TABLE `eco_teacher_quizzes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_teacher_quiz_owner` (`teacher_id`);

--
-- Indexes for table `eco_teacher_quiz_attempts`
--
ALTER TABLE `eco_teacher_quiz_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_teacher_attempt_quiz` (`quiz_id`),
  ADD KEY `idx_teacher_attempt_student` (`student_id`);

--
-- Indexes for table `learning_progress`
--
ALTER TABLE `learning_progress`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_course` (`user_id`,`course_id`),
  ADD KEY `fk_learning_course` (`course_id`);

--
-- Indexes for table `lessons`
--
ALTER TABLE `lessons`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_lesson_course` (`course_id`);

--
-- Indexes for table `lesson_progress`
--
ALTER TABLE `lesson_progress`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_lesson` (`user_id`,`lesson_id`),
  ADD KEY `fk_lesson_progress_lesson` (`lesson_id`);

--
-- Indexes for table `missions`
--
ALTER TABLE `missions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notification_user` (`user_id`),
  ADD KEY `idx_notification_read` (`is_read`);

--
-- Indexes for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_quiz_user` (`user_id`),
  ADD KEY `idx_quiz_date` (`attempted_at`);

--
-- Indexes for table `student_badges`
--
ALTER TABLE `student_badges`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_badge` (`user_id`,`badge_id`),
  ADD KEY `fk_student_badge_badge` (`badge_id`);

--
-- Indexes for table `student_missions`
--
ALTER TABLE `student_missions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_mission` (`user_id`,`mission_id`),
  ADD KEY `fk_student_mission_mission` (`mission_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `badges`
--
ALTER TABLE `badges`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `courses`
--
ALTER TABLE `courses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `ecoquest_arcade_scores`
--
ALTER TABLE `ecoquest_arcade_scores`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `eco_impact_logs`
--
ALTER TABLE `eco_impact_logs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `eco_teacher_announcements`
--
ALTER TABLE `eco_teacher_announcements`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `eco_teacher_missions`
--
ALTER TABLE `eco_teacher_missions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `eco_teacher_mission_progress`
--
ALTER TABLE `eco_teacher_mission_progress`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `eco_teacher_questions`
--
ALTER TABLE `eco_teacher_questions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `eco_teacher_quizzes`
--
ALTER TABLE `eco_teacher_quizzes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `eco_teacher_quiz_attempts`
--
ALTER TABLE `eco_teacher_quiz_attempts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `learning_progress`
--
ALTER TABLE `learning_progress`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `lessons`
--
ALTER TABLE `lessons`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `lesson_progress`
--
ALTER TABLE `lesson_progress`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `missions`
--
ALTER TABLE `missions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `student_badges`
--
ALTER TABLE `student_badges`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `student_missions`
--
ALTER TABLE `student_missions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `ecoquest_arcade_scores`
--
ALTER TABLE `ecoquest_arcade_scores`
  ADD CONSTRAINT `fk_arcade_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `eco_impact_logs`
--
ALTER TABLE `eco_impact_logs`
  ADD CONSTRAINT `fk_impact_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `eco_teacher_announcements`
--
ALTER TABLE `eco_teacher_announcements`
  ADD CONSTRAINT `fk_teacher_announcement_owner` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `eco_teacher_missions`
--
ALTER TABLE `eco_teacher_missions`
  ADD CONSTRAINT `fk_teacher_mission_owner` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `eco_teacher_mission_progress`
--
ALTER TABLE `eco_teacher_mission_progress`
  ADD CONSTRAINT `fk_teacher_mission_progress_mission` FOREIGN KEY (`mission_id`) REFERENCES `eco_teacher_missions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_teacher_mission_progress_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `eco_teacher_questions`
--
ALTER TABLE `eco_teacher_questions`
  ADD CONSTRAINT `fk_eco_teacher_question_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `eco_teacher_quizzes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `eco_teacher_quizzes`
--
ALTER TABLE `eco_teacher_quizzes`
  ADD CONSTRAINT `fk_teacher_quiz_owner` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `eco_teacher_quiz_attempts`
--
ALTER TABLE `eco_teacher_quiz_attempts`
  ADD CONSTRAINT `fk_teacher_attempt_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `eco_teacher_quizzes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_teacher_attempt_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `learning_progress`
--
ALTER TABLE `learning_progress`
  ADD CONSTRAINT `fk_learning_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_learning_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `lessons`
--
ALTER TABLE `lessons`
  ADD CONSTRAINT `fk_lesson_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `lesson_progress`
--
ALTER TABLE `lesson_progress`
  ADD CONSTRAINT `fk_lesson_progress_lesson` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_lesson_progress_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_badges`
--
ALTER TABLE `student_badges`
  ADD CONSTRAINT `fk_student_badge_badge` FOREIGN KEY (`badge_id`) REFERENCES `badges` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_student_badge_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_missions`
--
ALTER TABLE `student_missions`
  ADD CONSTRAINT `fk_student_mission_mission` FOREIGN KEY (`mission_id`) REFERENCES `missions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_student_mission_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
