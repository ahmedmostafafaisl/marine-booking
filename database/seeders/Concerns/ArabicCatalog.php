<?php

namespace Database\Seeders\Concerns;

/**
 * The Arabic text of the demo and bulk catalogue (categories, feature labels, options, requirements, booking options, activity titles).
 * The seeders write the English text exactly as before and put the Arabic next to it (`name_ar`, `title_ar`, ...). A text with no entry
 * here simply has no Arabic (NULL), which the app shows in English.
 *
 * Nothing here draws a random number, so the seeded data keeps its shape.
 */
final class ArabicCatalog
{
    /** English => Arabic, for every short text. */
    private const WORDS = [
        // Categories (demo)
        'Diving' => 'الغوص', 'Snorkeling' => 'الغطس بالأنبوب', 'Fishing' => 'صيد السمك', 'Boat Trips' => 'رحلات القوارب', 'Yacht Trips' => 'رحلات اليخوت',
        'Parasailing' => 'الإبحار المظلي', 'Jet Ski' => 'الجت سكي', 'Kayaking' => 'التجديف بالكاياك', 'Sea Safari' => 'السفاري البحري', 'Island Trips' => 'رحلات الجزر',
        'Dolphin Watching' => 'مشاهدة الدلافين', 'Sailing' => 'الإبحار الشراعي',
        // Categories (bulk)
        'Kitesurfing' => 'ركوب الأمواج بالطائرة الورقية', 'Windsurfing' => 'ركوب الأمواج بالشراع', 'Stand-Up Paddleboarding' => 'التجديف واقفاً على اللوح', 'Scuba Courses' => 'دورات الغوص بالأسطوانات',
        'Freediving Courses' => 'دورات الغوص الحر', 'Night Diving' => 'الغوص الليلي', 'Wreck Diving' => 'الغوص بين الحطام', 'Banana Boat' => 'قارب الموزة', 'Water Skiing' => 'التزلج على الماء',
        'Wakeboarding' => 'الويك بورد', 'Flyboarding' => 'الفلاي بورد', 'Glass-Bottom Boat' => 'القارب الزجاجي', 'Submarine Tours' => 'جولات الغواصة', 'Sunset Cruises' => 'رحلات الغروب البحرية',
        'Dinner Cruises' => 'رحلات العشاء البحرية', 'Deep-Sea Fishing' => 'صيد الأعماق', 'Fly Fishing' => 'صيد الذبابة', 'Spearfishing' => 'صيد الرمح', 'Sea Turtle Spotting' => 'مشاهدة السلاحف البحرية',
        'Whale Watching' => 'مشاهدة الحيتان', 'Bird Watching Cruises' => 'رحلات مراقبة الطيور', 'Mangrove Tours' => 'جولات أشجار المانغروف', 'Lagoon Tours' => 'جولات البحيرات الشاطئية',
        'Coastal Hiking and Swim' => 'المشي الساحلي والسباحة', 'Beach Camping' => 'التخييم على الشاطئ', 'Snorkel Safari' => 'سفاري الغطس', 'Private Island Day' => 'يوم في جزيرة خاصة',
        'Pearl Diving Experience' => 'تجربة الغوص لصيد اللؤلؤ', 'Surf Lessons' => 'دروس ركوب الأمواج', 'Bodyboarding' => 'البودي بورد', 'Canoeing' => 'التجديف بالزورق', 'Rowing Tours' => 'جولات التجديف',
        'Catamaran Trips' => 'رحلات الكاتاماران', 'Speedboat Rides' => 'رحلات القوارب السريعة', 'Jet Boat Thrills' => 'إثارة القارب النفاث', 'Underwater Photography' => 'التصوير تحت الماء',
        'Marine Biology Tours' => 'جولات الأحياء البحرية', 'Cave Snorkelling' => 'الغطس في الكهوف', 'Reef Restoration Dives' => 'غطسات ترميم الشعاب', 'Yoga on the Water' => 'اليوغا على الماء',

        // Places
        'Sharm El Sheikh' => 'شرم الشيخ', 'Hurghada' => 'الغردقة', 'Dahab' => 'دهب', 'Marsa Alam' => 'مرسى علم', 'Nuweiba' => 'نويبع', 'Aswan' => 'أسوان', 'Alexandria' => 'الإسكندرية',
        'Red Sea Coast' => 'ساحل البحر الأحمر', 'El Gouna' => 'الجونة', 'Nabq Bay' => 'خليج نبق', 'Sataya' => 'سطايا', 'Jeddah' => 'جدة', 'Yanbu' => 'ينبع', 'Aqaba' => 'العقبة', 'Ras Sudr' => 'رأس سدر',

        // Activity titles (demo)
        'Night Dive' => 'غوص ليلي', 'Wreck Dive Adventure' => 'مغامرة الغوص بين الحطام', 'Reef Exploration Dive' => 'غوص استكشاف الشعاب', 'Drift Dive Experience' => 'تجربة الغوص مع التيار',
        'Deep Wall Dive' => 'غوص الجدار العميق', 'Coral Garden Dive' => 'غوص حديقة المرجان', 'Coral Garden Snorkel Trip' => 'رحلة غطس في حديقة المرجان', 'Lagoon Snorkeling Tour' => 'جولة غطس في البحيرة',
        'Reef Snorkel Excursion' => 'رحلة غطس في الشعاب', 'Sunset Snorkel Trip' => 'رحلة غطس عند الغروب', 'Family Snorkel Adventure' => 'مغامرة غطس عائلية', 'Deep Sea Fishing Charter' => 'رحلة صيد في أعماق البحر',
        'Reef Fishing Trip' => 'رحلة صيد في الشعاب', 'Sunrise Fishing Expedition' => 'رحلة صيد عند الشروق', 'Night Fishing Adventure' => 'مغامرة صيد ليلية', 'Sport Fishing Excursion' => 'رحلة صيد رياضي',
        'Coastal Boat Cruise' => 'رحلة بحرية على الساحل', 'Full-Day Boat Trip' => 'رحلة قارب ليوم كامل', 'Sunset Boat Tour' => 'جولة قارب عند الغروب', 'Island Hopper Boat Trip' => 'رحلة قارب بين الجزر',
        'Bay Cruise' => 'رحلة بحرية في الخليج', 'Private Yacht Charter' => 'تأجير يخت خاص', 'Luxury Yacht Day Trip' => 'رحلة يخت فاخرة ليوم كامل', 'Sunset Yacht Cruise' => 'رحلة يخت عند الغروب',
        'VIP Yacht Experience' => 'تجربة يخت كبار الشخصيات', 'Tandem Parasailing Flight' => 'رحلة إبحار مظلي ثنائية', 'Solo Parasailing Adventure' => 'مغامرة إبحار مظلي فردية', 'Sunset Parasail Experience' => 'تجربة إبحار مظلي عند الغروب',
        'Jet Ski Safari' => 'سفاري الجت سكي', 'Solo Jet Ski Rental' => 'تأجير جت سكي فردي', 'Guided Jet Ski Tour' => 'جولة جت سكي مع مرشد', 'Jet Ski Adventure Ride' => 'مغامرة ركوب الجت سكي',
        'Mangrove Kayak Tour' => 'جولة كاياك في المانغروف', 'Sunset Kayaking Trip' => 'رحلة كاياك عند الغروب', 'Coastal Kayak Adventure' => 'مغامرة كاياك ساحلية', 'Guided Sea Kayak Tour' => 'جولة كاياك بحرية مع مرشد',
        'Desert & Sea Safari Combo' => 'باقة سفاري الصحراء والبحر', 'Full-Day Sea Safari' => 'سفاري بحري ليوم كامل', 'Bedouin Sea Safari Experience' => 'تجربة سفاري بحري بدوي',
        'Multi-Island Hopping Tour' => 'جولة التنقل بين عدة جزر', 'Paradise Island Day Trip' => 'رحلة يوم إلى جزيرة الجنة', 'Two-Island Snorkel & Sun Trip' => 'رحلة غطس وشمس إلى جزيرتين',
        'Dolphin House Boat Trip' => 'رحلة قارب إلى بيت الدلافين', 'Wild Dolphin Watching Tour' => 'جولة مشاهدة الدلافين البرية', 'Swim With Dolphins Excursion' => 'رحلة السباحة مع الدلافين',
        'Sunset Sailing Cruise' => 'رحلة إبحار شراعي عند الغروب', 'Full-Day Sailing Trip' => 'رحلة إبحار شراعي ليوم كامل', 'Traditional Dhow Sailing Tour' => 'جولة إبحار بمركب الداو التقليدي',
        'Catamaran Sailing Excursion' => 'رحلة إبحار بالكاتاماران',

        // Activity options (add-ons)
        'Underwater Photos Package' => 'باقة التصوير تحت الماء', 'Private Instructor' => 'مدرب خاص', 'Extra Tank' => 'أسطوانة إضافية', 'Underwater Camera Rental' => 'تأجير كاميرا تحت الماء',
        'Fish Feed Pack' => 'علبة طعام الأسماك', 'Beach Towel Rental' => 'تأجير منشفة شاطئ', 'Bait & Tackle Package' => 'باقة الطُعم والمعدات', 'Fish Cleaning Service' => 'خدمة تنظيف الأسماك',
        'Extra Rod Rental' => 'تأجير سنارة إضافية', 'BBQ Lunch Add-on' => 'إضافة غداء مشاوي', 'Snorkel Gear Rental' => 'تأجير معدات الغطس', 'Private Cabin' => 'كابينة خاصة', 'Champagne Service' => 'خدمة الشمبانيا',
        'Onboard Chef' => 'طاهٍ على متن اليخت', 'Water Sports Equipment' => 'معدات الرياضات المائية', 'Photo & Video Package' => 'باقة التصوير الفوتوغرافي والفيديو', 'Extended Flight Time' => 'وقت طيران إضافي',
        'Extra 15 Minutes' => '١٥ دقيقة إضافية', 'GoPro Rental' => 'تأجير كاميرا جو برو', 'Double Kayak Upgrade' => 'ترقية إلى كاياك مزدوج', 'Waterproof Bag Rental' => 'تأجير حقيبة مضادة للماء',
        'Bedouin Dinner Add-on' => 'إضافة عشاء بدوي', 'Camel Ride Extension' => 'إضافة ركوب الجمال', 'Buffet Lunch Upgrade' => 'ترقية إلى غداء بوفيه', 'Private Cabana' => 'كابانا خاصة',
        'Underwater Camera Package' => 'باقة الكاميرا تحت الماء', 'Wetsuit Rental' => 'تأجير بدلة غوص', 'Onboard Snacks & Drinks' => 'وجبات خفيفة ومشروبات على المتن', 'Sunset Photography Package' => 'باقة التصوير عند الغروب',
        'Underwater photo package' => 'باقة التصوير تحت الماء', 'Lunch box' => 'علبة غداء', 'Extra hour' => 'ساعة إضافية', 'Private guide' => 'مرشد خاص', 'Hotel pickup' => 'التوصيل من الفندق',
        'GoPro rental' => 'تأجير كاميرا جو برو', 'Wetsuit rental' => 'تأجير بدلة غوص', 'Souvenir t-shirt' => 'قميص تذكاري', 'Sunset drinks' => 'مشروبات الغروب',

        // Requirements
        'Valid government-issued ID required' => 'يجب إبراز هوية حكومية سارية', 'Please arrive 30 minutes before departure' => 'يرجى الحضور قبل موعد الانطلاق بـ ٣٠ دقيقة',
        'Basic swimming ability recommended' => 'يُنصح بإجادة السباحة الأساسية', 'Bring appropriate swimwear and sunscreen' => 'أحضر ملابس سباحة مناسبة وواقياً من الشمس',
        'Medical declaration required for guests over 50' => 'إقرار طبي مطلوب للضيوف فوق ٥٠ عاماً', 'Not recommended for pregnant guests' => 'لا يُنصح به للحوامل',
        'Comfortable non-slip footwear recommended' => 'يُنصح بحذاء مريح مانع للانزلاق', 'Basic swimming ability' => 'إجادة السباحة الأساسية', 'Minimum age as stated' => 'الحد الأدنى للعمر كما هو مذكور',
        'Bring a towel and swimwear' => 'أحضر منشفة وملابس سباحة', 'Valid ID or passport' => 'هوية أو جواز سفر ساري', 'Sun protection (hat and sunscreen)' => 'وقاية من الشمس (قبعة وواقي شمس)',
        'Signed liability waiver' => 'إقرار إخلاء مسؤولية موقع', 'Good general health' => 'صحة عامة جيدة', 'Closed-toe shoes for the boat' => 'حذاء مغلق للقارب', 'No alcohol before the trip' => 'ممنوع تناول الكحول قبل الرحلة',
        'Advance booking at least 24 hours before' => 'الحجز المسبق قبل ٢٤ ساعة على الأقل', 'Valid diving certification' => 'شهادة غوص سارية', 'Arrive 30 minutes early' => 'الحضور قبل ٣٠ دقيقة',

        // Inclusions and exclusions (demo and bulk)
        'Safety equipment' => 'معدات السلامة', 'Professional guide' => 'مرشد محترف', 'Bottled water' => 'مياه معبأة', 'Life jackets' => 'سترات النجاة', 'Hotel transportation' => 'المواصلات من الفندق',
        'Personal expenses' => 'المصاريف الشخصية', 'Gratuities/tips' => 'البقشيش', 'Alcoholic beverages' => 'المشروبات الكحولية', 'Professional photography' => 'التصوير الاحترافي', 'Travel insurance' => 'تأمين السفر',
        'All safety equipment' => 'جميع معدات السلامة', 'Snorkelling gear' => 'معدات الغطس', 'Soft drinks and water' => 'مشروبات غازية ومياه', 'Hotel pickup and drop-off' => 'التوصيل من الفندق وإليه',
        'Lunch on board' => 'غداء على المتن', 'Fresh fruit' => 'فواكه طازجة', 'Underwater photos' => 'صور تحت الماء', 'Towels' => 'مناشف', 'Fuel and port fees' => 'الوقود ورسوم الميناء', 'Insurance' => 'التأمين',
        'Gratuities' => 'البقشيش', 'Alcoholic drinks' => 'المشروبات الكحولية', 'Souvenir photos' => 'صور تذكارية', 'Park entrance fees' => 'رسوم دخول المحمية', 'Equipment rental upgrades' => 'ترقيات تأجير المعدات',

        // Booking options
        'Standard' => 'قياسي', 'Private Trip' => 'رحلة خاصة', 'Private Charter' => 'تأجير خاص', 'Per Hour' => 'بالساعة', 'Per Trip' => 'للرحلة', '4 Hour Package' => 'باقة ٤ ساعات',
        'Standard Flight' => 'رحلة قياسية', 'Per Unit' => 'للوحدة', 'Private Group' => 'مجموعة خاصة',

        // Feature labels (demo)
        'Dive Depth (m)' => 'عمق الغوص (م)', 'Certification Required' => 'الشهادة مطلوبة', 'Equipment Included' => 'المعدات مشمولة', 'BCD' => 'سترة التحكم بالطفو', 'Regulator' => 'منظم التنفس',
        'Wetsuit' => 'بدلة الغوص', 'Tank' => 'أسطوانة', 'Fins' => 'زعانف', 'Instructor Included' => 'المدرب مشمول', 'Difficulty' => 'مستوى الصعوبة', 'Intermediate' => 'متوسط', 'Premium' => 'مميز', 'VIP' => 'كبار الشخصيات', 'Guide Included' => 'المرشد مشمول',
        'Boat Type' => 'نوع القارب', 'Speedboat' => 'قارب سريع', 'Sailboat' => 'قارب شراعي', 'Catamaran' => 'كاتاماران', 'Duration (hours)' => 'المدة (ساعات)', 'Marine Life Highlights' => 'أبرز الكائنات البحرية',
        'Fishing Type' => 'نوع الصيد', 'Deep Sea' => 'أعماق البحر', 'Reef' => 'الشعاب', 'Yacht' => 'يخت', 'Traditional Boat' => 'قارب تقليدي', 'Experience Required' => 'الخبرة مطلوبة', 'Maximum Fishermen' => 'أقصى عدد من الصيادين',
        'Refreshments Included' => 'المرطبات مشمولة', 'Max Capacity' => 'السعة القصوى', 'Yacht Size (ft)' => 'حجم اليخت (قدم)', 'Crew Included' => 'الطاقم مشمول', 'Catering Included' => 'الطعام مشمول', 'Luxury Tier' => 'مستوى الفخامة',
        'Max Height (m)' => 'أقصى ارتفاع (م)', 'Tandem Available' => 'الطيران الثنائي متاح', 'Minimum Weight (kg)' => 'أقل وزن (كجم)', 'Photo Package Available' => 'باقة التصوير متاحة', 'Engine Power (cc)' => 'قوة المحرك (سي سي)',
        'License Required' => 'الرخصة مطلوبة', 'Guided Tour' => 'جولة مع مرشد', 'Max Speed (km/h)' => 'أقصى سرعة (كم/س)', 'Kayak Type' => 'نوع الكاياك', 'Single' => 'فردي', 'Double' => 'مزدوج', 'Inflatable' => 'قابل للنفخ',
        'Guided' => 'مع مرشد', 'Vehicle Type' => 'نوع المركبة', 'Boat Only' => 'قارب فقط', 'Boat + Jeep Combo' => 'قارب + جيب', 'Meals Included' => 'الوجبات مشمولة', 'Minimum Age' => 'الحد الأدنى للعمر',
        'Number of Islands' => 'عدد الجزر', 'Lunch Included' => 'الغداء مشمول', 'Snorkeling Included' => 'الغطس مشمول', 'Transport Type' => 'نوع النقل', 'Ferry' => 'عبّارة', 'Sighting Guarantee' => 'ضمان المشاهدة',
        'Swim With Dolphins' => 'السباحة مع الدلافين', 'Vessel Type' => 'نوع المركب', 'Traditional Dhow' => 'مركب داو تقليدي', 'Skipper Included' => 'القبطان مشمول', 'Sunset Option' => 'خيار الغروب',
        // Feature labels (bulk)
        'Maximum depth (m)' => 'أقصى عمق (م)', 'Maximum group size' => 'أقصى حجم للمجموعة', 'Equipment included' => 'المعدات مشمولة', 'Certification required' => 'الشهادة مطلوبة', 'Hotel pickup available' => 'التوصيل من الفندق متاح',
        'Languages' => 'اللغات', 'Meals' => 'الوجبات', 'Best season' => 'أفضل موسم', 'Highlights' => 'أبرز المعالم', 'Boat type' => 'نوع القارب',
        // Select values (demo and bulk keys, ucfirst'd)
        'Beginner' => 'مبتدئ', 'Advanced' => 'متقدم',
        'En' => 'الإنجليزية', 'Ar' => 'العربية', 'De' => 'الألمانية', 'Ru' => 'الروسية', 'Fr' => 'الفرنسية', 'It' => 'الإيطالية', 'None' => 'بدون', 'Snack' => 'وجبة خفيفة', 'Lunch' => 'غداء',
        'Full meal' => 'وجبة كاملة', 'Spring' => 'الربيع', 'Summer' => 'الصيف', 'Autumn' => 'الخريف', 'Winter' => 'الشتاء', 'Glass bottom' => 'قاع زجاجي', 'Dhow' => 'داو',

        // Text feature values
        'Parrotfish, clownfish, sea turtles' => 'سمك الببغاء، سمك المهرج، السلاحف البحرية', 'Reef sharks, rays, colorful coral' => 'أسماك قرش الشعاب، الراي، المرجان الملون',
        'Crystal-clear water' => 'مياه صافية كالكريستال', 'Small groups only' => 'مجموعات صغيرة فقط', 'Sea turtles often seen' => 'تُشاهد السلاحف البحرية كثيراً', 'Perfect for beginners' => 'مثالي للمبتدئين',
        'Includes a hot lunch' => 'يشمل غداءً ساخناً', 'Spectacular coral gardens' => 'حدائق مرجانية مذهلة',
    ];

    /** Demo activity descriptions: the English template (with %s = place) => the Arabic one. */
    private const DESCRIPTIONS = [
        "A guided scuba diving excursion exploring %s's underwater reef system, led by certified local dive instructors." => 'رحلة غوص بالأسطوانات مع مرشد لاستكشاف الشعاب المرجانية تحت الماء في %s، بقيادة مدربي غوص محليين معتمدين.',
        "A relaxed half-day snorkeling trip over %s's shallow coral gardens, suitable for all swimming levels." => 'رحلة غطس هادئة لنصف يوم فوق حدائق المرجان الضحلة في %s، مناسبة لجميع مستويات السباحة.',
        'A chartered fishing trip departing from %s, targeting local game fish with experienced crew.' => 'رحلة صيد مستأجرة تنطلق من %s لصيد الأسماك المحلية مع طاقم من ذوي الخبرة.',
        "A scenic boat excursion along %s's coastline, including stops at popular swimming spots." => 'رحلة قارب ساحرة على طول ساحل %s، مع التوقف عند أشهر أماكن السباحة.',
        'A private yacht charter departing from %s, with dedicated crew and premium onboard amenities.' => 'رحلة يخت خاصة تنطلق من %s، مع طاقم مخصص ووسائل راحة فاخرة على المتن.',
        "A parasailing flight over %s's coastline, offering panoramic aerial views of the bay." => 'رحلة إبحار مظلي فوق ساحل %s تمنحك إطلالة جوية بانورامية على الخليج.',
        "A jet ski excursion along %s's coastline, available as a guided tour or independent rental." => 'رحلة جت سكي على طول ساحل %s، متاحة كجولة مع مرشد أو كتأجير مستقل.',
        "A guided kayaking tour through %s's calm coastal waters and mangrove channels." => 'جولة كاياك مع مرشد عبر المياه الساحلية الهادئة وقنوات المانغروف في %s.',
        'A combined sea and desert safari excursion departing from %s, blending marine and Bedouin desert experiences.' => 'رحلة سفاري تجمع البحر والصحراء تنطلق من %s، وتمزج بين التجربة البحرية والصحراوية البدوية.',
        'A full-day island-hopping trip visiting pristine islands near %s, with time for swimming and relaxing.' => 'رحلة ليوم كامل بين جزر بكر قرب %s، مع وقت للسباحة والاسترخاء.',
        "A boat trip to %s's dolphin sanctuary, offering the chance to observe (and sometimes swim with) wild spinner dolphins." => 'رحلة قارب إلى محمية الدلافين في %s، تتيح لك مشاهدة الدلافين البرية (وأحياناً السباحة معها).',
        "A sailing excursion along %s's coastline aboard a traditional or modern sailing vessel." => 'رحلة إبحار شراعي على طول ساحل %s على متن مركب شراعي تقليدي أو حديث.',
    ];

    /** Bulk activity descriptions, same order as BulkPools::activityDescription(): {category} and {city} are filled in. */
    public const BULK_DESCRIPTIONS = [
        'ar' => [
            'انضم إلى مجموعة صغيرة في نزهة لا تُنسى ({category}) في {city}. جميع المعدات وطاقم ودود وذو خبرة مشمولون.',
            'تجربة ({category}) هادئة مناسبة لمن يجربها لأول مرة، مع إرشادات واضحة ومعدات أمان ووقت كافٍ على الماء قرب {city}.',
            'اكتشف أجمل ما في {city} في رحلة ({category}) هذه. يمكن ترتيب التوصيل من الفندق، وتُقدَّم مرطبات خفيفة على المتن.',
            'أشهر رحلات ({category}) لدينا من {city}: مجموعات صغيرة ومياه هادئة وطاقم يعرف كل مكان يستحق التوقف.',
        ],
        'ar_tail' => [
            'يرجى الحضور قبل موعد الانطلاق بـ ٣٠ دقيقة.',
            'ارتدِ ملابس خفيفة وأحضر واقياً من الشمس.',
            'أحضر منشفة وملابس للتبديل.',
            'تعمل الرحلات في جميع الأحوال الجوية باستثناء أقساها.',
        ],
    ];

    /** The bulk activity title is "{before} {category} {after}"; in Arabic it reads "{category} – {after} {before}". */
    private const BULK_BEFORE = [
        'Sunrise' => 'عند الشروق', 'Sunset' => 'عند الغروب', 'Private' => 'الخاصة', 'Family' => 'للعائلات', 'Premium' => 'المميزة', 'Classic' => 'الكلاسيكية', 'Full Day' => 'ليوم كامل', 'Half Day' => 'لنصف يوم',
        'Beginner' => 'للمبتدئين', 'Advanced' => 'للمتقدمين', 'VIP' => 'لكبار الشخصيات', 'Weekend' => 'في نهاية الأسبوع', 'Hidden Reef' => 'في الشعاب الخفية', 'Open Water' => 'في المياه المفتوحة', 'Relaxed' => 'الهادئة',
    ];

    private const BULK_AFTER = [
        'Adventure' => 'مغامرة', 'Experience' => 'تجربة', 'Escape' => 'رحلة هروب', 'Expedition' => 'رحلة استكشافية', 'Trip' => 'رحلة', 'Tour' => 'جولة', 'Day Out' => 'نزهة يومية', 'Journey' => 'رحلة', 'Outing' => 'نزهة', 'Session' => 'جلسة',
    ];

    /** The Arabic of a bulk title; the seeder passes the words it picked, so no extra random draw is needed. */
    public static function bulkTitle(string $before, string $category, string $after): ?string
    {
        $c = self::t($category);
        $b = self::BULK_BEFORE[$before] ?? null;
        $a = self::BULK_AFTER[$after] ?? null;

        return $c !== null && $b !== null && $a !== null ? "{$c} – {$a} {$b}" : null;
    }

    /** The Arabic of an English text, or null when there is none. */
    public static function t(?string $english): ?string
    {
        return $english === null ? null : (self::WORDS[$english] ?? null);
    }

    /** The Arabic of a demo-activity description template (the %s stays for the place). */
    public static function description(string $englishTemplate): ?string
    {
        return self::DESCRIPTIONS[$englishTemplate] ?? null;
    }

    /** "Night Dive - Hurghada" => "غوص ليلي - الغردقة"; null when either part has no Arabic. */
    public static function titleAt(string $fragment, string $place): ?string
    {
        $f = self::t($fragment);
        $p = self::t($place);

        return $f !== null && $p !== null ? "{$f} - {$p}" : null;
    }

    /** A feature option list [{key, label}] with the Arabic label of each option; keys without Arabic are left out. */
    public static function options(?array $options): ?array
    {
        if (! $options) {
            return null;
        }

        $ar = [];
        foreach ($options as $option) {
            $label = self::t($option['label'] ?? null);
            if ($label !== null) {
                $ar[] = ['key' => $option['key'], 'label' => $label];
            }
        }

        return $ar === [] ? null : $ar;
    }
}
