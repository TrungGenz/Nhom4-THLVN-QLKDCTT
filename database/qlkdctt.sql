-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: qlkdctt
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `bien_ban_vi_pham`
--

DROP TABLE IF EXISTS `bien_ban_vi_pham`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bien_ban_vi_pham` (
  `ma_bb` int(11) NOT NULL AUTO_INCREMENT,
  `ma_pm` int(11) NOT NULL,
  `ma_nd` int(11) NOT NULL,
  `noi_dung_vi_pham` text DEFAULT NULL,
  `tam_ngung_muon` tinyint(1) NOT NULL DEFAULT 0,
  `tu_ngay` date DEFAULT NULL,
  `den_ngay` date DEFAULT NULL,
  `co_boi_hoan` tinyint(1) NOT NULL DEFAULT 0,
  `hinh_thuc_boi_hoan` varchar(100) DEFAULT NULL,
  `so_tien_boi_hoan` decimal(12,2) NOT NULL DEFAULT 0.00,
  `vat_boi_hoan` varchar(255) DEFAULT NULL,
  `ngay_lap` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`ma_bb`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bien_ban_vi_pham`
--

LOCK TABLES `bien_ban_vi_pham` WRITE;
/*!40000 ALTER TABLE `bien_ban_vi_pham` DISABLE KEYS */;
/*!40000 ALTER TABLE `bien_ban_vi_pham` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chi_tiet_muon`
--

DROP TABLE IF EXISTS `chi_tiet_muon`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chi_tiet_muon` (
  `ma_ct` int(11) NOT NULL AUTO_INCREMENT,
  `ma_pm` int(11) NOT NULL,
  `ma_dc` int(11) NOT NULL,
  `so_luong_muon` int(11) NOT NULL,
  `tinh_trang_khi_tra` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`ma_ct`),
  KEY `ma_pm` (`ma_pm`),
  KEY `ma_dc` (`ma_dc`),
  CONSTRAINT `chi_tiet_muon_ibfk_1` FOREIGN KEY (`ma_pm`) REFERENCES `phieu_muon` (`ma_pm`) ON DELETE CASCADE,
  CONSTRAINT `chi_tiet_muon_ibfk_2` FOREIGN KEY (`ma_dc`) REFERENCES `dung_cu` (`ma_dc`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chi_tiet_muon`
--

LOCK TABLES `chi_tiet_muon` WRITE;
/*!40000 ALTER TABLE `chi_tiet_muon` DISABLE KEYS */;
INSERT INTO `chi_tiet_muon` VALUES (1,1,4,1,'Tốt'),(2,1,3,1,'Tốt'),(3,4,4,1,'Tốt'),(4,4,1,1,'Tốt'),(5,4,2,1,'Tốt'),(6,5,7,1,'Tốt'),(7,6,4,1,'Tốt'),(8,7,4,1,'Tốt'),(9,8,7,1,'Tốt'),(10,9,4,1,'Tốt'),(11,10,8,10,'Tốt'),(12,11,4,1,'Tốt'),(13,13,4,1,NULL),(14,14,4,1,NULL),(15,15,4,1,'Tốt'),(16,16,4,1,NULL),(17,17,7,1,NULL);
/*!40000 ALTER TABLE `chi_tiet_muon` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `dung_cu`
--

DROP TABLE IF EXISTS `dung_cu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dung_cu` (
  `ma_dc` int(11) NOT NULL AUTO_INCREMENT,
  `ten_dc` varchar(100) NOT NULL,
  `nhom_mon` varchar(100) DEFAULT NULL,
  `loai_dc` varchar(50) NOT NULL,
  `don_vi_tinh` varchar(20) NOT NULL,
  `so_luong_tong` int(11) NOT NULL DEFAULT 0,
  `so_luong_dang_muon` int(11) NOT NULL DEFAULT 0,
  `so_luong_giu` int(11) NOT NULL DEFAULT 0,
  `so_luong_hong` int(11) NOT NULL DEFAULT 0,
  `so_luong_kha_dung` int(11) NOT NULL DEFAULT 0,
  `tinh_trang` enum('Tốt','Hư hỏng','Bảo trì') DEFAULT 'Tốt',
  `hinh_anh` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`ma_dc`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `dung_cu`
--

LOCK TABLES `dung_cu` WRITE;
/*!40000 ALTER TABLE `dung_cu` DISABLE KEYS */;
INSERT INTO `dung_cu` VALUES (1,'Bóng đá Động Lực số 5','Bóng đá','Bóng đá','Quả',20,0,0,0,18,'Tốt',NULL),(2,'Vợt cầu lông Yonex','Cầu lông','Cầu lông','Cây',15,0,0,0,15,'Tốt',NULL),(3,'Bóng chuyền Thăng Long','Bóng chuyền','Bóng chuyền','Quả',12,0,0,0,10,'Tốt',NULL),(4,'22Nệm tập thể dục','Điền kinh','Thể dục dụng cụ','Tấm',10,1,0,0,6,'Tốt',NULL),(7,'22Nệm tập thể dục','Điền kinh','Thể dục dụng cụ','Tấm',20,0,1,0,9,'Tốt',NULL),(8,'bóng đá','Bóng đá','bóng đá','quả',10,0,0,0,10,'Tốt',NULL),(9,'cầu lông','Cầu lông','trái banh','quả',0,0,0,0,0,'Tốt',NULL),(10,'cầu lông','Cầu lông','','Cái',5,0,0,0,5,'Tốt',NULL);
/*!40000 ALTER TABLE `dung_cu` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nguoi_dung`
--

DROP TABLE IF EXISTS `nguoi_dung`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nguoi_dung` (
  `ma_nd` int(11) NOT NULL AUTO_INCREMENT,
  `ho_ten` varchar(100) NOT NULL,
  `lop` varchar(50) DEFAULT NULL,
  `ten_dang_nhap` varchar(50) NOT NULL,
  `mat_khau` varchar(255) NOT NULL,
  `vai_tro` enum('admin','thukho','nguoimuon') DEFAULT 'nguoimuon',
  `trang_thai` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `bat_buoc_doi_mk` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`ma_nd`),
  UNIQUE KEY `ten_dang_nhap` (`ten_dang_nhap`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nguoi_dung`
--

LOCK TABLES `nguoi_dung` WRITE;
/*!40000 ALTER TABLE `nguoi_dung` DISABLE KEYS */;
INSERT INTO `nguoi_dung` VALUES (1,'Võ Trương Bảo Trung',NULL,'admin','123456','admin','Active',0),(2,'Thủ Kho Thể Chất',NULL,'thukho','123456','thukho','Active',0),(3,'Nguyễn Văn A',NULL,'sinhvien1','123456','nguoimuon','Active',0),(4,'trung',NULL,'123','123','nguoimuon','Active',0),(5,'lập',NULL,'sinh viên','$2y$10$Pbts1rbqajepl/8hBOPSuu/omvk2IWSB.99P96VxFMD.Swsqfi6UW','nguoimuon','Active',0);
/*!40000 ALTER TABLE `nguoi_dung` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `phieu_muon`
--

DROP TABLE IF EXISTS `phieu_muon`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `phieu_muon` (
  `ma_pm` int(11) NOT NULL AUTO_INCREMENT,
  `ma_nd` int(11) NOT NULL,
  `ngay_muon` datetime DEFAULT current_timestamp(),
  `han_tra` datetime NOT NULL,
  `ngay_tra_thuc_te` datetime DEFAULT NULL,
  `trang_thai` varchar(50) NOT NULL DEFAULT 'Chờ duyệt',
  `ghi_chu` text DEFAULT NULL,
  `ly_do_tu_choi` text DEFAULT NULL,
  PRIMARY KEY (`ma_pm`),
  KEY `ma_nd` (`ma_nd`),
  CONSTRAINT `phieu_muon_ibfk_1` FOREIGN KEY (`ma_nd`) REFERENCES `nguoi_dung` (`ma_nd`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `phieu_muon`
--

LOCK TABLES `phieu_muon` WRITE;
/*!40000 ALTER TABLE `phieu_muon` DISABLE KEYS */;
INSERT INTO `phieu_muon` VALUES (1,3,'2026-12-01 09:22:43','2026-12-16 09:22:00','2026-12-02 01:20:00','Đã trả','',NULL),(4,4,'2026-12-02 07:41:59','2026-12-03 07:41:00','2026-12-02 01:42:00','Đã trả','',NULL),(5,1,'2026-12-02 08:27:00','2026-12-02 08:26:00','2026-12-03 15:47:00','Đã trả','',NULL),(6,3,'2026-12-02 08:30:27','2026-12-19 08:33:00','2026-12-03 15:18:00','Đã trả','2',NULL),(7,5,'2026-12-02 08:34:30','2026-12-04 08:36:00','2026-12-03 15:08:00','Đã trả','1',NULL),(8,4,'2026-12-03 21:18:06','2026-12-09 21:18:00','2026-12-03 15:47:00','Đã trả','',NULL),(9,3,'2026-12-03 21:37:17','2026-12-14 21:37:00','2026-12-03 15:47:00','Đã trả','',NULL),(10,4,'2026-12-03 21:48:12','2026-12-03 21:47:00','2026-12-03 15:50:00','Đã trả','',NULL),(11,4,'2026-12-09 07:21:20','2026-12-30 07:21:00','2026-12-09 16:22:00','Đã trả','',NULL),(13,4,'2026-12-09 08:29:53','2026-12-08 07:29:00',NULL,'Quá hạn','',NULL),(14,4,'2026-12-09 08:30:25','2026-12-09 08:32:00',NULL,'Quá hạn','',NULL),(15,4,'2026-12-09 08:40:25','2026-12-09 08:42:00','2026-12-09 16:22:00','Đã trả','',NULL),(16,4,'2026-12-24 23:05:00','2027-01-01 01:05:00','2026-12-09 23:09:19','Đã trả','',NULL),(17,4,'2026-12-09 23:08:00','2026-12-18 01:08:00',NULL,'Chờ duyệt','',NULL);
/*!40000 ALTER TABLE `phieu_muon` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-09 23:13:02
