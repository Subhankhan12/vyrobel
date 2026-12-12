<?php

// I18N-01 — th translation of lang/en/php/support/platform/platform_customers.php (written by ops/i18n/apply.php; edit through the pipeline, not by hand)

return [
    'bucket_unverified' => 'ยังไม่ยืนยันเกิน 7 วัน',
    'bucket_unverified_definition' => 'สร้างมาแล้วเกิน 7 วัน และไม่มีผู้ใช้คนใดยืนยันที่อยู่อีเมล',
    'bucket_never_signed_in' => 'ไม่เคยเข้าสู่ระบบ',
    'bucket_never_signed_in_definition' => 'ไม่มีผู้ใช้คนใดเคยเข้าสู่ระบบสำเร็จ ⚠️ เซสชันตอนสมัครไม่นับเป็นการเข้าสู่ระบบ จึงหมายความว่า “ไม่เคยกลับมาหลังสมัคร”',
    'bucket_via_x' => 'สร้างผ่าน X',
    'bucket_via_x_definition' => 'สมัครผ่าน X ซึ่ง X ไม่ได้พิสูจน์ที่อยู่อีเมลเหมือนที่ Google ทำ — เป็นความเสี่ยงที่ยอมรับไว้แล้วว่าอาจมีผู้สมัครด้วยอีเมลของผู้อื่นก่อน แสดงไว้เพื่อตรวจสอบ ไม่ดำเนินการใด ๆ โดยอัตโนมัติ',
    'bucket_abandoned' => 'การสมัครที่ถูกละทิ้ง (เกิน 30 วัน)',
    'bucket_abandoned_definition' => 'สร้างมาแล้วเกิน 30 วัน ไม่มีใครยืนยันที่อยู่อีเมล และไม่มีใครเคยเข้าสู่ระบบ เปิดพื้นที่ทำงานนั้นเพื่อระงับการใช้งาน แล้วลบด้วยรหัสผ่านของคุณ ระบบไม่เคยลบอะไรโดยอัตโนมัติ',
    'bucket_abandoned_definition_auto' => 'สร้างมาแล้วเกิน 30 วัน ไม่มีใครยืนยันที่อยู่อีเมล และไม่มีใครเคยเข้าสู่ระบบ การล้างข้อมูลอัตโนมัติเปิดอยู่: แต่ละรายการจะได้รับอีเมลเตือน และจะถูกลบ 14 วันต่อมาหากไม่มีใครเข้าสู่ระบบ พื้นที่ทำงานภายใน ที่ถูกล็อก และที่ได้รับการคุ้มครองจะไม่ถูกแตะต้องเลย',
    'status_active' => 'ใช้งานอยู่',
    'status_trialing' => 'อยู่ในช่วงทดลองใช้ฟรี',
    'status_suspended' => 'ระงับการใช้งานแล้ว',
    'status_cancelled' => 'ยกเลิกแล้ว',
    'status_archived' => 'เก็บถาวรแล้ว',
    'subscription_trialing' => 'อยู่ในช่วงทดลองใช้ฟรี',
    'subscription_active' => 'ใช้งานอยู่ — เรียกเก็บเงินแล้ว',
    'subscription_past_due' => 'ค้างชำระ',
    'subscription_canceled' => 'ยกเลิกแล้ว',
    'subscription_incomplete' => 'ยังไม่สมบูรณ์',
    'subscription_paused' => 'หยุดชั่วคราว',
    'plan_on_free_trial' => ':plan · ทดลองใช้ฟรี',
    'plan_complimentary' => ':plan · มอบให้ฟรี',
];
