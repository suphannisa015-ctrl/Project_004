# Student Academic Deficiency Tracking System

## วิธีใช้งานบน XAMPP

1. เปิด XAMPP และ start Apache, MySQL
2. เปิด phpMyAdmin ที่ http://localhost/phpmyadmin
3. Importไฟล์ SQL จาก [sql/schema.sql](sql/schema.sql)
4. เปิดเว็บที่ http://localhost/test004
5. เข้าสู่ระบบด้วย
   - Admin: admin / admin
   - Teacher: teacher1 / admin
   - Student: student1 / admin

## โครงสร้างหลัก

- config/ : การตั้งค่าเชื่อมต่อฐานข้อมูล
- includes/ : ฟังก์ชันกลางและ Session helper
- modules/student/ : หน้าใช้งานนักเรียน/ผู้ปกครอง
- modules/teacher/ : หน้าใช้งานครู
- modules/admin/ : หน้าใช้งานผู้ดูแลระบบ
- sql/ : SQL schema และข้อมูลตัวอย่าง
- uploads/ : ไฟล์ที่อัปโหลด
