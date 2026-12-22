/*
SQLyog Enterprise v12.4.3 (64 bit)
MySQL - 5.5.15 : Database - humble
*********************************************************************
*/

/*!40101 SET NAMES utf8 */;

/*!40101 SET SQL_MODE=''*/;

/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*Data for the table `humble_categories` */

insert  into `humble_categories`(`id`,`text`) values
(1,'Logical Model'),
(2,'Entity'),
(3,'Utility'),
(4,'Component'),
(5,'Other');

/*Data for the table `humble_packages` */

insert  into `humble_packages`(`id`,`text`) values
(1,'humble'),
(2,'Workflow Editor'),
(3,'Framework'),
(4,'Application'),
(5,'Other');

/*Data for the table `humble_templaters` */

insert  into `humble_templaters`(`id`,`templater`,`extension`,`description`) values 
(1,'Smarty','tpl','Smarty'),
(2,'Twig','twig','Twig'),
(3,'Blade','blade','Blade'),
(4,'Rain3','rain','Rain 3'),
(5,'TBS','tbs','Tiny But Strong'),
(6,'PHP','php','PHP'),
(7,'PHPTal','phptal','PHP TAL'),
(8,'DWOO','tpl','DWOO (deprecated?)'),
(9,'Mustache','mustache','Mustache'),
(10,'Latte','latte','Latte'),
(11,'Savant','savant','Savant'),
(12,'Volt','phtml','Volt'),
(13,'Slim','php','SlimPHP'),
(14,'Plates','tpl','Plates'),
(15,'Pug','pug','Pug PHP');


/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;
