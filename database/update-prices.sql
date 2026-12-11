-- Run ONCE on a database created from an earlier dormfinder.sql to apply the student-friendly
-- sample prices (bedspace from P1,500, shared rooms up to P4,000). Fresh installs already have them.
-- Only the original sample listings (is_demo = 1) are touched. Back up first.
START TRANSACTION;
UPDATE dormitories SET room_type_id=2, monthly_rent=4000.00, capacity=2, description='A calm shared room near campus, with comfortable desks and a sunlit window. Fictional academic demonstration listing.' WHERE id=2 AND is_demo=1;
UPDATE dormitories SET room_type_id=1, monthly_rent=1800.00 WHERE id=3 AND is_demo=1;
UPDATE dormitories SET room_type_id=2, name='Harborlight Rooms', monthly_rent=4000.00, description='A roomy shared room with space to study, recharge, and make yourself at home. Fictional academic demonstration listing.' WHERE id=4 AND is_demo=1;
UPDATE dormitories SET room_type_id=2, monthly_rent=3800.00 WHERE id=5 AND is_demo=1;
UPDATE dormitories SET room_type_id=1, monthly_rent=1500.00 WHERE id=6 AND is_demo=1;
UPDATE dormitories SET room_type_id=1, monthly_rent=1700.00, capacity=4, description='A cozy bedspace with warm light and a quiet place to focus. Fictional academic demonstration listing.' WHERE id=7 AND is_demo=1;
UPDATE dormitories SET room_type_id=2, monthly_rent=4000.00, description='An airy shared loft with a small kitchenette. Fictional academic demonstration listing.' WHERE id=9 AND is_demo=1;
UPDATE dormitories SET room_type_id=1, monthly_rent=2000.00 WHERE id=10 AND is_demo=1;
UPDATE dormitories SET room_type_id=1, monthly_rent=2200.00, capacity=4, description='A bedspace with a desk and shared laundry area. Fictional academic demonstration listing.' WHERE id=11 AND is_demo=1;
-- Bedspaces and shared rooms no longer come with a private bathroom.
DELETE da FROM dormitory_amenities da JOIN dormitories d ON d.id=da.dormitory_id WHERE da.amenity_id=6 AND d.is_demo=1 AND d.room_type_id IN (1,2);
-- As in a fresh install, air conditioning stays only on sample rooms from P3,500.
DELETE da FROM dormitory_amenities da JOIN dormitories d ON d.id=da.dormitory_id WHERE da.amenity_id=2 AND d.is_demo=1 AND d.id IN (7,11);
COMMIT;
