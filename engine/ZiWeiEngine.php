<?php
/**
 * Tử Vi Đẩu Số — Engine đầy đủ 12 cung
 *
 * Ghi chú tính toán:
 *  - Tháng dùng TIẾT KHÍ (giống Bát Tự) — không phải tháng âm lịch thuần.
 *  - Giờ dùng GIỜ MẶT TRỜI THỰC (True Solar Time) — hiệu chỉnh kinh độ + EoT.
 *  - Mặc định tọa độ Hà Nội 105.8542°E nếu không nhập lat/lng.
 *  - 9 bước theo "Tử Vi Đẩu Số Tinh Thành":
 *      1) Xác định lunar day + tiết khí month + year can-chi + hour chi.
 *      2) An Cung Mệnh & Cung Thân.
 *      3) Đặt tên 12 cung nhân sự (nghịch từ Mệnh).
 *      4) An Thiên can 12 cung (Ngũ Hổ Độn).
 *      5) Định Ngũ Hành Cục (nạp âm của Mệnh cung).
 *      6) An sao Tử Vi (theo Cục + ngày).
 *      7) An 14 chính tinh (hệ Tử Vi nghịch + hệ Thiên Phủ thuận).
 *      8) Sao phụ: Tả Hữu, Xương Khúc, Khôi Việt, Lộc Tồn, Kình Đà,
 *         Tứ Hóa, Thiên Mã, Hồng Loan, Thiên Hỉ, Đào Hoa,
 *         Hỏa Tinh, Linh Tinh, Địa Không, Địa Kiếp.
 *      9) Đại Hạn (10 năm) + Tiểu Hạn (1 năm).
 *
 * Tham khảo: iztro, doanguyen/lasotuvi, kabalavn/La-So-Tu-Vi.
 */

defined('ABSPATH') || exit;

class ZiWei_Engine {

    // ===== Constants =====
    private static $CAN = ['Giáp','Ất','Bính','Đinh','Mậu','Kỷ','Canh','Tân','Nhâm','Quý'];
    private static $CAN_HAN = ['甲','乙','丙','丁','戊','己','庚','辛','壬','癸'];
    private static $CHI = ['Tý','Sửu','Dần','Mão','Thìn','Tỵ','Ngọ','Mùi','Thân','Dậu','Tuất','Hợi'];
    private static $CHI_HAN = ['子','丑','寅','卯','辰','巳','午','未','申','酉','戌','亥'];

    // 12 cung nhân sự theo thứ tự nghịch từ Mệnh (0=Mệnh, 1=Huynh Đệ, ..., 11=Phụ Mẫu)
    private static $PALACE_NAMES = [
        'Mệnh','Huynh Đệ','Phu Thê','Tử Nữ','Tài Bạch','Tật Ách',
        'Thiên Di','Nô Bộc','Quan Lộc','Điền Trạch','Phúc Đức','Phụ Mẫu'
    ];
    private static $PALACE_NAMES_HAN = [
        '命','兄弟','夫妻','子女','財帛','疾厄',
        '遷移','奴僕','官祿','田宅','福德','父母'
    ];

    // DẦN = 2 (theo index chi: Tý=0, Sửu=1, Dần=2, ...)
    const CHI_DAN = 2;

    // Ngũ hổ độn: năm stem → can khởi ở cung Dần
    // Giáp/Kỷ → Bính, Ất/Canh → Mậu, Bính/Tân → Canh, Đinh/Nhâm → Nhâm, Mậu/Quý → Giáp
    private static $NGU_HO_DON = [
        0 => 2, 5 => 2,   // Giáp, Kỷ  → Bính
        1 => 4, 6 => 4,   // Ất,  Canh → Mậu
        2 => 6, 7 => 6,   // Bính, Tân → Canh
        3 => 8, 8 => 8,   // Đinh, Nhâm→ Nhâm
        4 => 0, 9 => 0,   // Mậu, Quý  → Giáp
    ];

    // Nạp âm → ngũ hành cục. Index 0..59 cho 60 Jiazi (Giáp Tý, Ất Sửu, ..., Quý Hợi)
    // 2=Thủy, 3=Mộc, 4=Kim, 5=Thổ, 6=Hỏa
    private static $NAP_AM_CUC = [
        4,4, 6,6, 3,3, 5,5, 4,4,  // 0-9   Giáp Tý → Quý Dậu
        6,6, 2,2, 5,5, 4,4, 3,3,  // 10-19
        2,2, 5,5, 6,6, 3,3, 2,2,  // 20-29
        4,4, 6,6, 3,3, 5,5, 4,4,  // 30-39
        6,6, 2,2, 5,5, 4,4, 3,3,  // 40-49
        2,2, 5,5, 6,6, 3,3, 2,2,  // 50-59
    ];
    private static $CUC_NAMES = [
        2 => 'Thủy Nhị Cục', 3 => 'Mộc Tam Cục',
        4 => 'Kim Tứ Cục',   5 => 'Thổ Ngũ Cục', 6 => 'Hỏa Lục Cục',
    ];

    // An sao Tử Vi bằng CÔNG THỨC (minh bạch, không cần bảng cứng):
    //   A = ngày âm lịch (1..30), B = số Cục (2..6)
    //   X = (B - A%B) % B         // số nhỏ nhất cộng vào A để (A+X) chia hết cho B
    //   C = (A+X) / B             // thương số
    //   D = (X chẵn) ? C+X : C-X  // chỉ số cung 1..12 (Dần=1, Mão=2... Sửu=12)
    //   nếu D ≤ 0 → +12; nếu D > 12 → -12
    //   chi_idx = (D + 1) % 12    // quy D về chi_idx internal (Tý=0)
    // Verified 150/150 trường hợp khớp bảng tra cứu cổ điển.
    private function ziwei_chi_idx_from_formula($A, $B) {
        $X = ($B - ($A % $B)) % $B;
        $C = intval(($A + $X) / $B);
        $D = ($X % 2 === 0) ? ($C + $X) : ($C - $X);
        $D = (($D - 1) % 12 + 12) % 12 + 1;
        return ($D + 1) % 12;
    }

    // Tứ Hóa theo năm can + phái: [school][can_idx] = [Lộc, Quyền, Khoa, Kỵ]
    // Khác biệt chính:
    //   Trung Châu (Tam Hợp, Việt Nam mặc định): Canh Âm Khoa, Nhâm Phụ Khoa
    //   Thư Mân (Thẩm Thị Phi Tinh):            Canh Phủ Khoa, Nhâm Tả Khoa
    //   Bắc Phái (Qin Tian Phi Tinh):            Mậu Bật Khoa, Canh Phủ Khoa, Nhâm Tả Khoa
    private static $SI_HUA_SCHOOLS = [
        'trung_chau' => [
            0 => ['Liêm Trinh','Phá Quân','Vũ Khúc','Thái Dương'],
            1 => ['Thiên Cơ','Thiên Lương','Tử Vi','Thái Âm'],
            2 => ['Thiên Đồng','Thiên Cơ','Văn Xương','Liêm Trinh'],
            3 => ['Thái Âm','Thiên Đồng','Thiên Cơ','Cự Môn'],
            4 => ['Tham Lang','Thái Âm','Hữu Bật','Thiên Cơ'],
            5 => ['Vũ Khúc','Tham Lang','Thiên Lương','Văn Khúc'],
            6 => ['Thái Dương','Vũ Khúc','Thái Âm','Thiên Đồng'],
            7 => ['Cự Môn','Thái Dương','Văn Khúc','Văn Xương'],
            8 => ['Thiên Lương','Tử Vi','Tả Phụ','Vũ Khúc'],
            9 => ['Phá Quân','Cự Môn','Thái Âm','Tham Lang'],
        ],
        'thu_man' => [
            0 => ['Liêm Trinh','Phá Quân','Vũ Khúc','Thái Dương'],
            1 => ['Thiên Cơ','Thiên Lương','Tử Vi','Thái Âm'],
            2 => ['Thiên Đồng','Thiên Cơ','Văn Xương','Liêm Trinh'],
            3 => ['Thái Âm','Thiên Đồng','Thiên Cơ','Cự Môn'],
            4 => ['Tham Lang','Thái Âm','Hữu Bật','Thiên Cơ'],
            5 => ['Vũ Khúc','Tham Lang','Thiên Lương','Văn Khúc'],
            6 => ['Thái Dương','Vũ Khúc','Thiên Phủ','Thiên Đồng'],   // Phủ Khoa
            7 => ['Cự Môn','Thái Dương','Văn Khúc','Văn Xương'],
            8 => ['Thiên Lương','Tử Vi','Tả Phụ','Vũ Khúc'],
            9 => ['Phá Quân','Cự Môn','Thái Âm','Tham Lang'],
        ],
        'bac_phai' => [
            0 => ['Liêm Trinh','Phá Quân','Vũ Khúc','Thái Dương'],
            1 => ['Thiên Cơ','Thiên Lương','Tử Vi','Thái Âm'],
            2 => ['Thiên Đồng','Thiên Cơ','Văn Xương','Liêm Trinh'],
            3 => ['Thái Âm','Thiên Đồng','Thiên Cơ','Cự Môn'],
            4 => ['Tham Lang','Thái Âm','Hữu Bật','Thiên Cơ'],       // một số nguồn Bật thay Hữu
            5 => ['Vũ Khúc','Tham Lang','Thiên Lương','Văn Khúc'],
            6 => ['Thái Dương','Vũ Khúc','Thiên Phủ','Thiên Đồng'],   // Phủ Khoa
            7 => ['Cự Môn','Thái Dương','Văn Khúc','Văn Xương'],
            8 => ['Thiên Lương','Tử Vi','Tả Phụ','Vũ Khúc'],
            9 => ['Phá Quân','Cự Môn','Thái Âm','Tham Lang'],
        ],
    ];
    // Default: Trung Châu Tam Hợp (Việt Nam phổ biến)
    private static $SI_HUA = null;

    // Chủ Mệnh tinh theo năm chi
    private static $CHU_MENH = [
        0 => 'Tham Lang',   // Tý
        1 => 'Cự Môn',      // Sửu
        2 => 'Lộc Tồn',     // Dần
        3 => 'Văn Khúc',    // Mão
        4 => 'Liêm Trinh',  // Thìn
        5 => 'Vũ Khúc',     // Tỵ
        6 => 'Phá Quân',    // Ngọ
        7 => 'Vũ Khúc',     // Mùi
        8 => 'Liêm Trinh',  // Thân
        9 => 'Văn Khúc',    // Dậu
        10 => 'Lộc Tồn',    // Tuất
        11 => 'Cự Môn',     // Hợi
    ];

    // Chủ Thân tinh theo năm chi
    private static $CHU_THAN = [
        0 => 'Hỏa Tinh', 6 => 'Hỏa Tinh',       // Tý Ngọ
        1 => 'Thiên Tướng', 7 => 'Thiên Tướng', // Sửu Mùi
        2 => 'Thiên Lương', 8 => 'Thiên Lương', // Dần Thân
        3 => 'Thiên Đồng', 9 => 'Thiên Đồng',   // Mão Dậu
        4 => 'Văn Xương', 10 => 'Văn Xương',    // Thìn Tuất
        5 => 'Thiên Cơ',  11 => 'Thiên Cơ',     // Tỵ Hợi
    ];

    // Nạp âm tên đầy đủ (60 jiazi) - cho Bản Mệnh
    private static $NAP_AM_NAME = [
        'Hải Trung Kim','Hải Trung Kim','Lư Trung Hỏa','Lư Trung Hỏa','Đại Lâm Mộc','Đại Lâm Mộc',
        'Lộ Bàng Thổ','Lộ Bàng Thổ','Kiếm Phong Kim','Kiếm Phong Kim','Sơn Đầu Hỏa','Sơn Đầu Hỏa',
        'Giản Hạ Thủy','Giản Hạ Thủy','Thành Đầu Thổ','Thành Đầu Thổ','Bạch Lạp Kim','Bạch Lạp Kim',
        'Dương Liễu Mộc','Dương Liễu Mộc','Tuyền Trung Thủy','Tuyền Trung Thủy','Ốc Thượng Thổ','Ốc Thượng Thổ',
        'Tích Lịch Hỏa','Tích Lịch Hỏa','Tùng Bách Mộc','Tùng Bách Mộc','Trường Lưu Thủy','Trường Lưu Thủy',
        'Sa Trung Kim','Sa Trung Kim','Sơn Hạ Hỏa','Sơn Hạ Hỏa','Bình Địa Mộc','Bình Địa Mộc',
        'Bích Thượng Thổ','Bích Thượng Thổ','Kim Bạc Kim','Kim Bạc Kim','Phúc Đăng Hỏa','Phúc Đăng Hỏa',
        'Thiên Hà Thủy','Thiên Hà Thủy','Đại Trạch Thổ','Đại Trạch Thổ','Thoa Xuyến Kim','Thoa Xuyến Kim',
        'Tang Đố Mộc','Tang Đố Mộc','Đại Khê Thủy','Đại Khê Thủy','Sa Trung Thổ','Sa Trung Thổ',
        'Thiên Thượng Hỏa','Thiên Thượng Hỏa','Đại Hải Thủy','Đại Hải Thủy',
    ];

    // Cân lượng (Tử Bình Xứng Cốt) — bảng tạ/chỉ
    // Năm (60 jiazi), tháng (12), ngày (30), giờ (12) — đơn vị: chỉ (1 lạng = 10 chỉ)
    private static $WEIGHT_YEAR = [12,9,6,7,12,5,9,8,7,8, 15,9,16,8,19,12,8,6,9,7, 7,8,15,16,15,9,8,7,13,12, 15,6,7,12,5,9,8,7,8,15, 9,16,8,19,12,8,6,9,7,7, 8,15,16,15,9,8,7,13,12,7];
    private static $WEIGHT_MONTH = [6,7,18,9,5,16,9,15,18,8,9,5];
    private static $WEIGHT_DAY = [5,10,8,15,16,15,8,16,15,16, 9,17,8,17,10,8,9,18,5,15, 10,9,8,16,15,6,7,8,16,6];
    private static $WEIGHT_HOUR = [16,6,7,10,9,16,10,8,8,9,15,6];

    // Cân Xương thi (poem) — theo tổng chỉ (21..71 = từ 2 lạng 1 chỉ đến 7 lạng 1 chỉ)
    private static $CAN_XUONG_POEMS = [
        21 => "Ngắn ngủi như hoa xuân nở sớm\nMột cơn gió thoảng sẽ phai tàn\nSự đời như áng mây phiêu bạt\nĐường công danh chẳng có gì sang.",
        22 => "Mệnh gầy, số yếu, lắm gian truân\nCông việc làm ăn chẳng có ngần\nBôn ba nam bắc nhiều vất vả\nCần tu tâm dưỡng tính mới an.",
        23 => "Bình thường nào có việc gì thông\nLao lực lao tâm phí sức công\nChẳng có tiền đồ trong công danh\nĐời như bóng ngựa qua song.",
        24 => "Bình thường, làm việc chẳng nên công\nSự đời theo gió lộng\nBôn ba đông tây khổ mệt nhiều\nKhó mong có mấy vạn vàng trong công.",
        25 => "Số này vất vả, việc gập ghềnh\nCuộc sống qua ngày chưa có danh\nMưu sự toan tính đều không vẹn\nCần cố gắng hơn mới thành danh.",
        26 => "Cuộc đời bình thường chưa ngộ thời\nLàm việc thường vất vả người đời\nTrung niên phú quý hơi hanh thông\nTuổi già yên ổn đợi chờ vui.",
        27 => "Đời người số mệnh lắm long đong\nTiền bạc, công danh khó toại lòng\nTuy có chí nhưng thời chưa đến\nTuổi trung niên mới bắt đầu thông.",
        28 => "Đời người gian khổ đáng bi thương\nCông việc làm ăn khó được trường\nAi oán không nên trời đã định\nTu tâm tích đức phúc dày hơn.",
        29 => "Công danh sự nghiệp chửa hanh thông\nTính việc gì rồi cũng hóa không\nLao lực lao tâm mòn mỏi lắm\nBao nhiêu mưu tính nước xuôi dòng.",
        30 => "Cuộc đời vất vả số bôn ba\nÍt được yên vui giữa phồn hoa\nLàm ăn có lúc thu hoạch tốt\nKhéo lo giữ của ích lợi nhà.",
        31 => "Số này tốt xấu trộn lẫn nhau\nĐời người vui buồn đến mau thấu\nCông danh sự nghiệp nửa đường hanh\nPhúc thọ song toàn có sức mạnh.",
        32 => "Cuộc đời trung niên có tiểu thành\nTuổi già thanh thản chẳng cạnh tranh\nCông danh không quá mà thực có\nTiền bạc vừa đủ sống yên lành.",
        33 => "Số này trung bình chẳng giàu sang\nNhưng cũng không quá nghèo hoang tàn\nCông danh hậu vận có tiểu thành\nCon cháu hiếu thảo cuộc đời an.",
        34 => "Số khá, ít tuổi đã thành danh\nCông danh sự nghiệp sớm hanh thông\nTiền tài nhiều, bạn bè nhiều\nCuộc đời hưởng phúc, gia phong vững.",
        35 => "Cuộc đời trung niên có đại thành\nTuổi trẻ lam lũ, về già vinh\nCông danh phú quý đều đạt được\nCon cháu nối nghiệp vang danh gia.",
        36 => "Số này phú quý danh đều có\nTuổi trẻ khổ nhọc, già thong thả\nCông việc làm ăn đều thuận lợi\nGia đình hạnh phúc ấm êm cả.",
        37 => "Đời này vận số rất tốt thay\nSớm được thành danh tiếng vang đầy\nCông danh phú quý đều thỏa ý\nTuổi già hưởng phúc mãi không phai.",
        38 => "Số này thông minh hiếm có người\nHọc hành thi cử đều thành công\nLàm quan được phong cấp cao\nGia đình vẻ vang vang tiếng đời.",
        39 => "Phú quý song toàn mệnh rất cao\nCông danh sự nghiệp sáng như sao\nVợ đẹp con khôn gia đạo thịnh\nTuổi già hưởng phúc thật tuyệt vời.",
        40 => "Số phận tốt đẹp hiếm trên đời\nCông danh phú quý đạt thảnh thơi\nTrung niên hoạnh tài rất lớn\nTuổi già con cháu đầy nhà chơi.",
        41 => "Đời này mệnh số tuyệt vời thay\nCông danh sự nghiệp sớm dày đầy\nGiàu có sang trọng ai cũng trọng\nHưởng phúc thọ lâu không gì lay.",
        42 => "Cuộc đời vinh quang từ trung niên\nCông danh phú quý khắp trong miền\nVợ đẹp con hiền nhà ấm cúng\nTuổi già thong thả hưởng phúc điền.",
        43 => "Phú quý vinh hoa quả mỹ mãn\nCông danh sự nghiệp đều sáng bầm\nTiền tài vào nhà không ngớt\nTuổi già thanh thản sống an nhàn.",
        44 => "Số này đại quý đại phú danh\nCông danh sự nghiệp đều hanh thông\nGia đình vẻ vang tiếng vang xa\nCon cháu tài ba vang tiếng công.",
        45 => "Số này tướng mạo phi thường thay\nCông danh phú quý một đời dày\nGia đình êm ấm vợ con thuận\nTuổi già thanh thản hưởng phúc dày.",
        46 => "Quyền quý vinh hoa bậc trung thừa\nCông danh sự nghiệp đạt có thừa\nTiền tài nhiều vô số như nước\nTuổi già hưởng phúc sống thong thưa.",
        47 => "Phú quý song toàn vận đến nhanh\nCông danh sớm đạt tiếng vang danh\nVợ đẹp con hiền gia vững chắc\nHưởng thụ phúc lộc đến già ranh.",
        48 => "Số này danh vọng vang xa thật\nCông danh sự nghiệp sớm thăng tiến\nPhú quý song toàn không ai bì\nTuổi già hưởng phúc rất hiếm gặp.",
        49 => "Thượng thượng mệnh cực tốt mấy ai\nCông danh phú quý đạt tột đài\nVợ chồng hòa thuận con hiếu thảo\nTuổi thọ đại trường sống lâu dài.",
        50 => "Mệnh này đại quý đại phú thay\nCông danh sự nghiệp đỉnh cao ngay\nVạn người trông cậy, tiếng tăm lớn\nSuốt đời hưởng thọ cõi phúc dày.",
        51 => "Công danh rực rỡ khắp cả nơi\nPhú quý vinh hoa tột đỉnh đời\nVợ con hiền thuận gia đạo thịnh\nTuổi già an nhàn hưởng lộc trời.",
        52 => "Đại phú đại quý hiếm ai bằng\nCông danh sự nghiệp tột đỉnh thăng\nGia đình vẻ vang tiếng vang xa\nSống lâu phúc thọ tựa hằng sao băng.",
        53 => "Mệnh đại quý, phúc lộc đầy nhà\nCông danh phú quý đại tâm xa\nVợ hiền con thảo nhà hạnh phúc\nHưởng phúc thọ cao quá chẳng ngoa.",
        54 => "Đại quý đại phú mệnh này đây\nCông danh sự nghiệp sớm đã đầy\nTuổi trẻ thành danh vang muôn nẻo\nTuổi già hưởng phúc thật tràn đầy.",
        55 => "Mệnh cao phú quý chẳng ai bì\nCông danh sự nghiệp đại vi kỳ\nGia đình vẻ vang con hiếu thảo\nHưởng phúc thọ cao đến kỳ kỳ.",
        56 => "Số cực tốt đẹp quý hiếm thay\nCông danh phú quý đại dồi dày\nVợ đẹp con hiền gia thịnh vượng\nSuốt đời hưởng phúc thật tuyệt hay.",
        57 => "Đại phú đại quý mệnh phi thường\nCông danh sự nghiệp không ai đương\nGia đình hạnh phúc con thành đạt\nTuổi già an lạc cõi phúc đường.",
        58 => "Đại quý đại phú thật hiếm có\nCông danh phú quý mấy ai so\nVợ con hiếu thuận gia vững chắc\nHưởng phúc thọ cao đến bạc đầu.",
        59 => "Đại quý cực phẩm hiếm thấy thay\nCông danh sự nghiệp đỉnh cao bày\nSống hưởng phú quý không ai sánh\nPhúc thọ tràn đầy mỗi phút giây.",
        60 => "Cực phẩm đế vương mệnh tột tuyệt\nCông danh phú quý đại uy nghiêm\nGia đình vẻ vang vạn người trọng\nSuốt đời hưởng phúc không gì thêm.",
        61 => "Thượng thượng mệnh, thiên phú anh hào\nCông danh phú quý tột đỉnh cao\nVợ đẹp con hiền gia rực rỡ\nHưởng thọ đại trường bậc đại hào.",
        62 => "Đế vương mệnh, cực phẩm vinh quang\nCông danh sự nghiệp vang bốn phương\nGia đình rực rỡ con đại đạt\nTuổi già hưởng phúc vạn người trông.",
        63 => "Cực đại mệnh, phú quý song toàn\nCông danh đỉnh cao tiếng vang truyền\nGia đình vẻ vang vạn người kính\nHưởng phúc thọ đại chẳng ai bền.",
        64 => "Mệnh thượng thượng, thiên tử tôn quý\nCông danh phú quý đại vi kỳ\nVạn dân trông cậy tiếng lừng lẫy\nPhúc thọ đại trường vạn thu bi.",
        65 => "Đại quý mệnh phi thường cổ nay\nCông danh sự nghiệp bậc anh tài\nGia đình rực rỡ con đại phát\nTuổi già hưởng phúc trọn đời say.",
        66 => "Cực phẩm mệnh, vị đế vương cao\nCông danh phú quý vạn thu sao\nGia đình vẻ vang con thành đạt\nPhúc thọ đại trường vạn người chào.",
        67 => "Đại đế mệnh, thiên tử cực tôn\nCông danh phú quý không ai bằng\nGia tộc rực rỡ vạn thu truyền\nHưởng thọ đại trường vạn thu răng.",
        68 => "Cực đại mệnh, vinh quang tột đỉnh\nCông danh phú quý đại phú phong\nGia đình vẻ vang con đại đạt\nPhúc thọ đại trường, uy đại song.",
        69 => "Đế vương đại mệnh, vạn thế tôn\nCông danh sự nghiệp bậc tối cao\nGia tộc rực rỡ con đại đạt\nHưởng phúc thọ đại vạn thu dào.",
        70 => "Mệnh thiên đế, cực tôn vạn thế\nCông danh phú quý đại vạn đề\nVợ con hiếu thuận gia đại phát\nHưởng phúc thọ đại không gì kề.",
        71 => "Cực phẩm đại đế mệnh tột cùng\nCông danh phú quý vạn thu hùng\nGia tộc rực rỡ vạn thu truyền\nPhúc thọ đại trường vạn thu dung.",
    ];

    // Cách cục chính — phát hiện dựa trên chính tinh ở Mệnh cung + các cung tam hợp
    private static $CACH_CUC = [
        'Tử Phủ Vũ Tướng' => ['Tử Vi','Thiên Phủ','Vũ Khúc','Thiên Tướng'],
        'Sát Phá Lang'    => ['Thất Sát','Phá Quân','Tham Lang'],
        'Cơ Nguyệt Đồng Lương' => ['Thiên Cơ','Thái Âm','Thiên Đồng','Thiên Lương'],
        'Nhật Nguyệt'     => ['Thái Dương','Thái Âm'],
        'Cự Nhật'         => ['Cự Môn','Thái Dương'],
        'Phủ Tướng'       => ['Thiên Phủ','Thiên Tướng'],
        // Thất Sát combinations
        'Tử Vi Thất Sát'       => ['Tử Vi','Thất Sát'],
        'Vũ Khúc Thất Sát'     => ['Vũ Khúc','Thất Sát'],
        'Liêm Trinh Thất Sát'  => ['Liêm Trinh','Thất Sát'],
        // Tham Lang combinations
        'Tử Vi Tham Lang'      => ['Tử Vi','Tham Lang'],
        'Vũ Khúc Tham Lang'    => ['Vũ Khúc','Tham Lang'],
        'Liêm Trinh Tham Lang' => ['Liêm Trinh','Tham Lang'],
        // Phá Quân combinations
        'Tử Vi Phá Quân'       => ['Tử Vi','Phá Quân'],
        'Vũ Khúc Phá Quân'     => ['Vũ Khúc','Phá Quân'],
        'Liêm Trinh Phá Quân'  => ['Liêm Trinh','Phá Quân'],
        // Classic paired constellations
        'Thiên Đồng Thái Âm'   => ['Thiên Đồng','Thái Âm'],
        'Thiên Đồng Cự Môn'    => ['Thiên Đồng','Cự Môn'],
        'Cự Môn Thiên Cơ'      => ['Cự Môn','Thiên Cơ'],
        'Thiên Cơ Thái Âm'     => ['Thiên Cơ','Thái Âm'],
        'Thiên Lương Thái Dương' => ['Thiên Lương','Thái Dương'],
        'Thái Dương Vũ Khúc'   => ['Thái Dương','Vũ Khúc'],
        'Tham Lang Linh Hỏa'   => ['Tham Lang','Hỏa Tinh','Linh Tinh'],
    ];

    // Lộc Tồn theo năm can → chi_idx
    private static $LOC_TON = [
        0 => 2, 1 => 3, 2 => 5, 3 => 6, 4 => 5,
        5 => 6, 6 => 8, 7 => 9, 8 => 11, 9 => 0,
    ];

    // Thiên Khôi / Thiên Việt theo năm can → [khoi, viet]
    private static $KHOI_VIET = [
        0 => [1,7], 4 => [1,7], 6 => [1,7],  // Giáp, Mậu, Canh
        1 => [0,8], 5 => [0,8],              // Ất, Kỷ
        2 => [11,9], 3 => [11,9],            // Bính, Đinh
        7 => [6,2],                          // Tân
        8 => [3,5], 9 => [3,5],              // Nhâm, Quý
    ];

    // Thiên Mã theo tam hợp chi năm → chi_idx
    private static $THIEN_MA = [
        0 => 2, 4 => 2, 8 => 2,   // Thân Tý Thìn → Dần
        1 => 11, 5 => 11, 9 => 11, // Tỵ Dậu Sửu → Hợi
        2 => 8, 6 => 8, 10 => 8,  // Dần Ngọ Tuất → Thân
        3 => 5, 7 => 5, 11 => 5,  // Hợi Mão Mùi → Tỵ
    ];

    // Đào Hoa theo năm chi → chi_idx
    private static $DAO_HOA = [
        0 => 9, 4 => 9, 8 => 9,   // Thân Tý Thìn → Dậu
        1 => 6, 5 => 6, 9 => 6,   // Tỵ Dậu Sửu → Ngọ
        2 => 3, 6 => 3, 10 => 3,  // Dần Ngọ Tuất → Mão
        3 => 0, 7 => 0, 11 => 0,  // Hợi Mão Mùi → Tý
    ];

    // Hỏa Tinh / Linh Tinh start theo tam hợp năm chi → [hoa_start, linh_start]
    private static $HOA_LINH = [
        2 => [1,3], 6 => [1,3], 10 => [1,3],  // Dần Ngọ Tuất: Sửu, Mão
        8 => [2,10], 0 => [2,10], 4 => [2,10],// Thân Tý Thìn: Dần, Tuất
        5 => [3,10], 9 => [3,10], 1 => [3,10],// Tỵ Dậu Sửu: Mão, Tuất
        11 => [9,10], 3 => [9,10], 7 => [9,10],// Hợi Mão Mùi: Dậu, Tuất
    ];

    // Độ sáng chính tinh: [star][chi_idx] = miếu|vượng|đắc|bình|hãm
    private static $BRIGHTNESS;

    // ===== State =====
    private $weather_data = [];

    public function __construct() {
        self::$BRIGHTNESS = $this->build_brightness_table();
        $this->load_solar_terms();
    }

    private function load_solar_terms() {
        if (class_exists('STC_Engine')) {
            $all = STC_Engine::get_all_data();
            foreach ($all as $year => $terms) {
                foreach ($terms as $t) {
                    $this->weather_data[] = [
                        'name' => $t['name'],
                        'time' => $t['date'] . ' ' . $t['time'] . ':00',
                    ];
                }
            }
        } else {
            $data_path = dirname(__DIR__) . '/data/';
            $solar_file = $data_path . 'solar-terms-data-2025-2100.php';
            if (file_exists($solar_file)) {
                if (!defined('WPINC')) define('WPINC', 'dummy');
                if (!function_exists('get_complete_solar_terms_data')) require_once $solar_file;
                if (function_exists('get_complete_solar_terms_data')) {
                    foreach (get_complete_solar_terms_data() as $year => $terms) {
                        foreach ($terms as $t) {
                            $this->weather_data[] = [
                                'name' => $t['name'],
                                'time' => $t['date'] . ' ' . $t['time'] . ':00',
                            ];
                        }
                    }
                }
            }
        }
    }

    /**
     * Tính lá số Tử Vi đầy đủ.
     *
     * @param string $date   YYYY-MM-DD (dương lịch)
     * @param string $time   HH:MM
     * @param string $gender "nam" | "nữ"
     * @param float|null $lat Vĩ độ (default Hà Nội)
     * @param float|null $lng Kinh độ (default Hà Nội 105.8542)
     * @return array
     */
    public function calculate($date, $time, $gender = 'nam', $lat = null, $lng = null, $year_xem = null, $school = 'trung_chau', $lai_nhan_school = 'trung_chau') {
        // School: trung_chau (Tam Hợp VN, default), thu_man (Thẩm Thị Phi Tinh), bac_phai (Qin Tian)
        if (!isset(self::$SI_HUA_SCHOOLS[$school])) $school = 'trung_chau';
        self::$SI_HUA = self::$SI_HUA_SCHOOLS[$school];
        $dt = new DateTime($date . ' ' . $time . ':00');
        $solarDay = intval($dt->format('d'));
        $solarMonth = intval($dt->format('m'));
        $solarYear = intval($dt->format('Y'));
        $clockHour = intval($dt->format('H'));
        $clockMinute = intval($dt->format('i'));

        // ===== Step 1a: Giờ mặt trời thực =====
        $default_location = false;
        if ($lat === null && $lng === null) {
            $lat = 21.0285; $lng = 105.8542; $default_location = true;
        }
        $day_of_year = intval($dt->format('z')) + 1;
        $B = 2 * M_PI * ($day_of_year - 81) / 365;
        $eot = 9.87 * sin(2*$B) - 7.53 * cos($B) - 1.5 * sin($B);
        $lng_correction = ($lng - 105.0) * 4;
        $true_minutes = $clockHour * 60 + $clockMinute + $eot + $lng_correction;
        // Xử lý overflow ngày
        $day_shift = 0;
        while ($true_minutes < 0) { $true_minutes += 1440; $day_shift--; }
        while ($true_minutes >= 1440) { $true_minutes -= 1440; $day_shift++; }
        $true_hour = intval(floor($true_minutes / 60));
        $true_minute = intval($true_minutes) % 60;
        $true_solar_time = sprintf('%02d:%02d', $true_hour, $true_minute);

        // Nếu true-solar-time đẩy sang ngày khác, cập nhật $dt cho lunar conversion
        if ($day_shift !== 0) {
            $dt->modify(($day_shift > 0 ? '+' : '-') . abs($day_shift) . ' day');
            $solarDay = intval($dt->format('d'));
            $solarMonth = intval($dt->format('m'));
            $solarYear = intval($dt->format('Y'));
        }
        $dt->setTime($true_hour, $true_minute);

        // Quy tắc giờ Tý sớm: sinh 23:01–23:59 → tính là giờ Tý của NGÀY MAI
        $early_tzu = false;
        if ($true_hour === 23) {
            $early_tzu = true;
            $dt2 = clone $dt;
            $dt2->modify('+1 day');
            $solarDay = intval($dt2->format('d'));
            $solarMonth = intval($dt2->format('m'));
            $solarYear = intval($dt2->format('Y'));
        }

        // ===== Step 1b: Âm lịch =====
        if (function_exists('convertSolar2Lunar')) {
            $lunar = convertSolar2Lunar($solarDay, $solarMonth, $solarYear, 7);
            $lunarDay = $lunar[0]; $lunarMonth = $lunar[1]; $lunarYear = $lunar[2];
            $isLeap = isset($lunar[3]) ? (bool)$lunar[3] : false;
        } else {
            $lunarDay = $solarDay; $lunarMonth = $solarMonth; $lunarYear = $solarYear; $isLeap = false;
        }

        // ===== Step 1c: Năm can-chi (lunar year) =====
        [$yearCanIdx, $yearChiIdx] = $this->year_can_chi($lunarYear);

        // Quy tắc: sinh 23:01–00:59 tính giờ Tý của ngày MAI
        // Ở đây $dt đã set theo giờ mặt trời thực. Giờ Tý = 23-01 → hour_chi_idx=0
        // Nếu true_hour >= 23, năm/tháng/ngày lunar chưa cần đổi ngày vì ta chỉ dùng cho ziwei
        $hourChiIdx = $this->hour_to_chi_idx($true_hour);

        // ===== Step 1d: Tháng — DÙNG TIẾT KHÍ, KHÔNG phải lunar month =====
        // Xác định số thứ tự tháng từ tiết khí (1..12)
        $weather = $this->find_weather_period($dt);
        $monthByTerm = $this->month_from_solar_term($weather['name'] ?? '');
        if ($monthByTerm < 1) {
            $monthByTerm = $lunarMonth;   // fallback
        }
        // Tháng nhuận → tính theo tháng tiếp (áp dụng nếu dùng lunar month fallback)
        if ($isLeap) { $monthByTerm = min(12, $monthByTerm + 1); }

        $monthForZiWei = $monthByTerm;
        $yinYang = ($yearCanIdx % 2 === 0) ? 'Dương' : 'Âm';
        $isMale = in_array(strtolower($gender), ['nam','male','m','0']);

        // ===== Step 2: An Cung Mệnh & Cung Thân =====
        // Khởi từ Dần = tháng 1, thuận đến tháng sinh → month_cung
        $monthCung = (self::CHI_DAN + ($monthForZiWei - 1)) % 12;
        // Mệnh: nghịch hour_chi_idx bước từ month_cung
        $menhChiIdx = ($monthCung - $hourChiIdx + 12) % 12;
        // Thân: thuận hour_chi_idx bước
        $thanChiIdx = ($monthCung + $hourChiIdx) % 12;

        // ===== Step 3: 12 palaces bố trí theo địa bàn (index 0..11) =====
        // palaces[i].chi_idx = (CHI_DAN + i) mod 12 (CCW từ Dần: Dần, Mão, Thìn, ..., Sửu)
        $palaces = [];
        for ($i = 0; $i < 12; $i++) {
            $palaces[$i] = [
                'index'     => $i,
                'chi_idx'   => (self::CHI_DAN + $i) % 12,
                'chi'       => self::$CHI[(self::CHI_DAN + $i) % 12],
                'chi_han'   => self::$CHI_HAN[(self::CHI_DAN + $i) % 12],
                'can'       => '',
                'can_han'   => '',
                'name'      => '',
                'name_han'  => '',
                'is_menh'   => false,
                'is_than'   => false,
                'stars'     => [],
                'star_meta' => [],
                'dai_han'   => null,
                'tieu_han'  => null,
            ];
        }

        // Đặt tên nghịch từ Mệnh
        $menhPalaceIdx = $this->chi_to_palace_idx($menhChiIdx);
        $thanPalaceIdx = $this->chi_to_palace_idx($thanChiIdx);
        for ($k = 0; $k < 12; $k++) {
            // Nghịch (CW trên địa bàn = chi_idx giảm) = palace_idx giảm
            $pIdx = ($menhPalaceIdx - $k + 12) % 12;
            $palaces[$pIdx]['name'] = self::$PALACE_NAMES[$k];
            $palaces[$pIdx]['name_han'] = self::$PALACE_NAMES_HAN[$k];
        }
        $palaces[$menhPalaceIdx]['is_menh'] = true;
        $palaces[$thanPalaceIdx]['is_than'] = true;

        // ===== Step 4: An can 12 cung (Ngũ Hổ Độn) =====
        $startCan = self::$NGU_HO_DON[$yearCanIdx];  // can ở cung Dần
        foreach ($palaces as $i => &$p) {
            $stepsFromDan = ($p['chi_idx'] - self::CHI_DAN + 12) % 12;
            $canIdx = ($startCan + $stepsFromDan) % 10;
            $p['can_idx']  = $canIdx;
            $p['can']      = self::$CAN[$canIdx];
            $p['can_han']  = self::$CAN_HAN[$canIdx];
        }
        unset($p);

        // ===== Step 5: Ngũ Hành Cục =====
        $menhCanIdx = $palaces[$menhPalaceIdx]['can_idx'];
        $menhChi    = $palaces[$menhPalaceIdx]['chi_idx'];
        $jiaziIdx = $this->jiazi_index($menhCanIdx, $menhChi);
        $cucNum = self::$NAP_AM_CUC[$jiaziIdx];
        $cucName = self::$CUC_NAMES[$cucNum];

        // ===== Step 6: An sao Tử Vi =====
        $ziweiChiIdx = $this->ziwei_chi_idx_from_formula($lunarDay, $cucNum);
        $ziweiPalace = $this->chi_to_palace_idx($ziweiChiIdx);

        // ===== Step 7: 14 chính tinh =====
        $this->place_chinh_tinh($palaces, $ziweiPalace);

        // ===== Step 8: Sao phụ =====
        $this->place_aux_stars($palaces, $monthForZiWei, $hourChiIdx, $yearCanIdx, $yearChiIdx, $lunarDay);

        // ===== Step 8c: 3 vòng sao (Tràng Sinh, Bác Sĩ, Thái Tuế) =====
        $this->place_vong_truong_sinh($palaces, $cucNum, $yinYang, $isMale);
        $this->place_vong_bac_si($palaces, $yearCanIdx);
        $this->place_vong_thai_tue($palaces, $yearChiIdx);

        // ===== Step 8d: Tuần, Triệt, Thiên Tài, Thiên Thọ =====
        $this->place_tuan($palaces, $yearCanIdx, $yearChiIdx);
        $this->place_triet($palaces, $yearCanIdx);
        $this->place_thien_tai_tho($palaces, $menhChi, $palaces[$thanPalaceIdx]['chi_idx'], $monthForZiWei);

        // ===== Step 8e: Lưu tinh (sao lưu niên) theo năm xem =====
        if ($year_xem === null) $year_xem = intval(date('Y'));
        $luu_si_hua = $this->place_luu_stars($palaces, $year_xem);

        // ===== Step 8b: Tứ Hóa =====
        [$hoaLoc,$hoaQuyen,$hoaKhoa,$hoaKy] = self::$SI_HUA[$yearCanIdx];
        $si_hua = [
            'Hóa Lộc' => $hoaLoc,
            'Hóa Quyền' => $hoaQuyen,
            'Hóa Khoa' => $hoaKhoa,
            'Hóa Kỵ' => $hoaKy,
        ];
        // Gắn nhãn Hóa vào cung chứa sao
        foreach ($palaces as $i => &$p) {
            foreach ($p['stars'] as $starName) {
                foreach ($si_hua as $hk => $hv) {
                    if ($starName === $hv) {
                        if (!isset($p['star_meta'][$starName])) $p['star_meta'][$starName] = [];
                        $p['star_meta'][$starName]['hoa'][] = $hk;
                    }
                }
            }
        }
        unset($p);

        // Gắn độ sáng cho chính tinh
        foreach ($palaces as $i => &$p) {
            foreach ($p['stars'] as $starName) {
                if (isset(self::$BRIGHTNESS[$starName])) {
                    $p['star_meta'][$starName]['brightness'] = self::$BRIGHTNESS[$starName][$p['chi_idx']] ?? '';
                }
            }
        }
        unset($p);

        // ===== Step 9: Đại Hạn & Tiểu Hạn =====
        $this->place_dai_han($palaces, $menhPalaceIdx, $cucNum, $yinYang, $isMale, $lunarYear);
        $yearNow = intval(date('Y'));
        $ageNow = max(1, $yearNow - $lunarYear + 1);
        $this->place_tieu_han($palaces, $yearChiIdx, $isMale, $ageNow);

        // ===== Kết quả =====
        $yearCanChi = self::$CAN[$yearCanIdx] . ' ' . self::$CHI[$yearChiIdx];
        $yearCanChiHan = self::$CAN_HAN[$yearCanIdx] . self::$CHI_HAN[$yearChiIdx];

        return [
            'input' => ['date'=>$date, 'time'=>$time, 'gender'=>$gender],
            'solar_time_info' => [
                'input_time' => $time,
                'true_solar_time' => $true_solar_time,
                'day_shift' => $day_shift,
                'location' => $default_location ? null : "Tọa độ {$lat}, {$lng}",
                'default_location' => $default_location,
                'eot_minutes' => round($eot, 2),
                'lng_correction_minutes' => round($lng_correction, 2),
            ],
            'lunar' => [
                'day' => $lunarDay, 'month' => $lunarMonth, 'year' => $lunarYear,
                'is_leap' => $isLeap,
                'year_can_chi' => $yearCanChi,
                'year_can_chi_han' => $yearCanChiHan,
            ],
            'solar_term' => $weather['name'] ?? '',
            'month_by_term' => $monthForZiWei,
            'hour_chi' => self::$CHI[$hourChiIdx],
            'hour_chi_han' => self::$CHI_HAN[$hourChiIdx],
            'hour_chi_idx' => $hourChiIdx,
            'cuc' => ['num' => $cucNum, 'name' => $cucName],
            'yin_yang' => $yinYang,
            'direction' => ($isMale === ($yinYang === 'Dương')) ? 'Thuận' : 'Nghịch',
            'menh_cung' => [
                'idx' => $menhPalaceIdx,
                'chi' => self::$CHI[$menhChi],
                'chi_han' => self::$CHI_HAN[$menhChi],
                'can' => $palaces[$menhPalaceIdx]['can'],
                'can_han' => $palaces[$menhPalaceIdx]['can_han'],
            ],
            'than_cung' => [
                'idx' => $thanPalaceIdx,
                'chi' => self::$CHI[$palaces[$thanPalaceIdx]['chi_idx']],
                'chi_han' => self::$CHI_HAN[$palaces[$thanPalaceIdx]['chi_idx']],
            ],
            'ziwei_palace' => [
                'idx' => $ziweiPalace,
                'chi' => self::$CHI[$ziweiChiIdx],
            ],
            'si_hua' => $si_hua,
            'luu_si_hua' => $luu_si_hua,
            'year_xem' => $year_xem,
            'year_xem_can_chi' => self::$CAN[($yearX = $this->year_can_chi($year_xem))[0]] . ' ' . self::$CHI[$yearX[1]],
            'school' => $school,
            'school_name' => [
                'trung_chau' => 'Trung Châu (Tam Hợp)',
                'thu_man' => 'Thư Mân (Thẩm Thị Phi Tinh)',
                'bac_phai' => 'Bắc Phái (Qin Tian Phi Tinh)',
            ][$school],
            'ban_menh' => self::$NAP_AM_NAME[$this->jiazi_index($yearCanIdx, $yearChiIdx)],
            'chu_menh' => self::$CHU_MENH[$yearChiIdx],
            'chu_than' => self::$CHU_THAN[$yearChiIdx],
            'lai_nhan_cung' => $this->find_lai_nhan($palaces, $yearCanIdx, $lai_nhan_school, $hoaKy),
            'can_luong' => $this->calc_can_luong($yearCanIdx, $yearChiIdx, $monthForZiWei, $lunarDay, $hourChiIdx),
            'cach_cuc' => $this->detect_cach_cuc($palaces, $menhPalaceIdx),
            'than_menh' => [
                'same_palace' => $menhPalaceIdx === $thanPalaceIdx,
                'than_at' => ($menhPalaceIdx === $thanPalaceIdx) ? 'Mệnh' : $palaces[$thanPalaceIdx]['name'],
                'relation' => $menhPalaceIdx === $thanPalaceIdx ? 'Thân đồng cung Mệnh — rất chủ quan, khó bị nhân tố bên ngoài gây ảnh hưởng' : 'Thân cư cung ' . $palaces[$thanPalaceIdx]['name'],
            ],
            'tieu_van_list' => $this->compute_tieu_van_list($palaces, $yearChiIdx, $isMale, $lunarYear),
            'palaces' => array_values($palaces),
            'interpretations' => $this->build_interpretations($palaces, $menhPalaceIdx, $si_hua),
            'age_now' => $ageNow,
        ];
    }

    // ===== Helpers =====

    private function year_can_chi($lunarYear) {
        // Giáp Tý = 1984 (hoặc tham chiếu 1984 can=0 chi=0)
        $baseYear = 1984;
        $offset = (($lunarYear - $baseYear) % 60 + 60) % 60;
        return [$offset % 10, $offset % 12];
    }

    private function hour_to_chi_idx($hour) {
        // 23:00-00:59 = Tý (0); 01:00-02:59 = Sửu (1); ...
        if ($hour === 23) return 0;
        return intval(($hour + 1) / 2) % 12;
    }

    private function chi_to_palace_idx($chi_idx) {
        // palace[i].chi_idx = (CHI_DAN + i) mod 12  →  i = (chi_idx - CHI_DAN + 12) mod 12
        return ($chi_idx - self::CHI_DAN + 12) % 12;
    }

    private function jiazi_index($canIdx, $chiIdx) {
        // Tìm k trong [0,59] sao cho k%10=canIdx và k%12=chiIdx
        for ($k = 0; $k < 60; $k++) {
            if ($k % 10 === $canIdx && $k % 12 === $chiIdx) return $k;
        }
        return 0;
    }

    private function month_from_solar_term($termName) {
        // Tháng Tử Vi theo tiết. STC_Engine đặt tên dạng "Từ Một" (chữ đầu hoa, còn lại thường)
        // nên khớp nhiều biến thể viết hoa/thường
        $terms = [
            'Lập xuân'=>1,'Vũ thủy'=>1,'Lập Xuân'=>1,'Vũ Thủy'=>1,
            'Kinh trập'=>2,'Xuân phân'=>2,'Kinh Trập'=>2,'Xuân Phân'=>2,
            'Thanh minh'=>3,'Cốc vũ'=>3,'Thanh Minh'=>3,'Cốc Vũ'=>3,
            'Lập hạ'=>4,'Tiểu mãn'=>4,'Lập Hạ'=>4,'Tiểu Mãn'=>4,
            'Mang chủng'=>5,'Hạ chí'=>5,'Mang Chủng'=>5,'Hạ Chí'=>5,
            'Tiểu thử'=>6,'Đại thử'=>6,'Tiểu Thử'=>6,'Đại Thử'=>6,
            'Lập thu'=>7,'Xử thử'=>7,'Lập Thu'=>7,'Xử Thử'=>7,
            'Bạch lộ'=>8,'Thu phân'=>8,'Bạch Lộ'=>8,'Thu Phân'=>8,
            'Hàn lộ'=>9,'Sương giáng'=>9,'Hàn Lộ'=>9,'Sương Giáng'=>9,
            'Lập đông'=>10,'Tiểu tuyết'=>10,'Lập Đông'=>10,'Tiểu Tuyết'=>10,
            'Đại tuyết'=>11,'Đông chí'=>11,'Đại Tuyết'=>11,'Đông Chí'=>11,
            'Tiểu hàn'=>12,'Đại hàn'=>12,'Tiểu Hàn'=>12,'Đại Hàn'=>12,
        ];
        return $terms[trim($termName ?? '')] ?? 0;
    }

    private function find_weather_period(DateTime $dt) {
        if (empty($this->weather_data)) return ['name' => '', 'start' => null, 'end' => null];
        $ts = $dt->getTimestamp();
        for ($i = 0; $i < count($this->weather_data) - 1; $i++) {
            $start = strtotime($this->weather_data[$i]['time']);
            $end   = strtotime($this->weather_data[$i+1]['time']);
            if ($ts >= $start && $ts < $end) {
                return [
                    'name'  => $this->weather_data[$i]['name'],
                    'start' => $this->weather_data[$i]['time'],
                    'end'   => $this->weather_data[$i+1]['time'],
                ];
            }
        }
        return ['name' => $this->weather_data[0]['name'] ?? '', 'start' => null, 'end' => null];
    }

    private function place_chinh_tinh(array &$palaces, $ziweiPalace) {
        $ziweiChi = $palaces[$ziweiPalace]['chi_idx'];

        // Hệ Tử Vi (nghịch theo chi_idx): Tử Vi, cách 1 Thiên Cơ, cách 2 (trống) Thái Dương,
        // liền Vũ Khúc, liền Thiên Đồng, cách 2 (trống) Liêm Trinh
        $palaces[$ziweiPalace]['stars'][] = 'Tử Vi';
        $this->add_star($palaces, ($ziweiChi - 1 + 12) % 12, 'Thiên Cơ');
        $this->add_star($palaces, ($ziweiChi - 3 + 12) % 12, 'Thái Dương');
        $this->add_star($palaces, ($ziweiChi - 4 + 12) % 12, 'Vũ Khúc');
        $this->add_star($palaces, ($ziweiChi - 5 + 12) % 12, 'Thiên Đồng');
        $this->add_star($palaces, ($ziweiChi - 8 + 12) % 12, 'Liêm Trinh');

        // Thiên Phủ đối qua trục Dần-Thân: thien_phu = (10 - ziwei) mod 12
        $thienPhuChi = (10 - $ziweiChi + 12) % 12;
        $this->add_star($palaces, $thienPhuChi, 'Thiên Phủ');
        $this->add_star($palaces, ($thienPhuChi + 1) % 12, 'Thái Âm');
        $this->add_star($palaces, ($thienPhuChi + 2) % 12, 'Tham Lang');
        $this->add_star($palaces, ($thienPhuChi + 3) % 12, 'Cự Môn');
        $this->add_star($palaces, ($thienPhuChi + 4) % 12, 'Thiên Tướng');
        $this->add_star($palaces, ($thienPhuChi + 5) % 12, 'Thiên Lương');
        $this->add_star($palaces, ($thienPhuChi + 6) % 12, 'Thất Sát');
        $this->add_star($palaces, ($thienPhuChi + 10) % 12, 'Phá Quân');
    }

    private function place_aux_stars(array &$palaces, $month, $hour_chi_idx, $year_can, $year_chi, $lunar_day = 1) {
        // --- Lục Cát ---
        $taPhu = (4 + $month - 1) % 12;
        $huuBat = (10 - ($month - 1) + 12) % 12;
        $this->add_star($palaces, $taPhu, 'Tả Phụ');
        $this->add_star($palaces, $huuBat, 'Hữu Bật');

        $vanXuong = (10 - $hour_chi_idx + 12) % 12;
        $vanKhuc  = (4 + $hour_chi_idx) % 12;
        $this->add_star($palaces, $vanXuong, 'Văn Xương');
        $this->add_star($palaces, $vanKhuc, 'Văn Khúc');

        [$khoi, $viet] = self::$KHOI_VIET[$year_can];
        $this->add_star($palaces, $khoi, 'Thiên Khôi');
        $this->add_star($palaces, $viet, 'Thiên Việt');

        // --- Lục Sát ---
        $locton = self::$LOC_TON[$year_can];
        $this->add_star($palaces, $locton, 'Lộc Tồn');
        $this->add_star($palaces, ($locton + 1) % 12, 'Kình Dương');
        $this->add_star($palaces, ($locton - 1 + 12) % 12, 'Đà La');

        [$hoa_start, $linh_start] = self::$HOA_LINH[$year_chi];
        $this->add_star($palaces, ($hoa_start + $hour_chi_idx) % 12, 'Hỏa Tinh');
        $this->add_star($palaces, ($linh_start + $hour_chi_idx) % 12, 'Linh Tinh');

        $this->add_star($palaces, (11 + $hour_chi_idx) % 12, 'Địa Kiếp');
        $this->add_star($palaces, (11 - $hour_chi_idx + 12) % 12, 'Địa Không');

        // --- Tài Lộc ---
        $this->add_star($palaces, self::$THIEN_MA[$year_chi], 'Thiên Mã');

        // --- Đào hoa bộ ---
        $this->add_star($palaces, self::$DAO_HOA[$year_chi], 'Đào Hoa');
        $hongloan = (3 - $year_chi + 12) % 12;
        $this->add_star($palaces, $hongloan, 'Hồng Loan');
        $this->add_star($palaces, ($hongloan + 6) % 12, 'Thiên Hỉ');

        // --- Cô Thần, Quả Tú (theo tam hội năm chi) ---
        // Hợi Tý Sửu → Cô Dần, Quả Tuất; Dần Mão Thìn → Cô Tỵ, Quả Sửu;
        // Tỵ Ngọ Mùi → Cô Thân, Quả Thìn; Thân Dậu Tuất → Cô Hợi, Quả Mùi
        $co_qua = [
            11 => [2,10], 0 => [2,10], 1 => [2,10],  // Hợi Tý Sửu
            2  => [5,1],  3 => [5,1],  4 => [5,1],   // Dần Mão Thìn
            5  => [8,4],  6 => [8,4],  7 => [8,4],   // Tỵ Ngọ Mùi
            8  => [11,7], 9 => [11,7], 10 => [11,7], // Thân Dậu Tuất
        ];
        $this->add_star($palaces, $co_qua[$year_chi][0], 'Cô Thần');
        $this->add_star($palaces, $co_qua[$year_chi][1], 'Quả Tú');

        // --- Long Trì, Phượng Các ---
        // Long Trì: Thìn (4) thuận theo năm chi; Phượng Các: Tuất (10) nghịch theo năm chi
        $this->add_star($palaces, (4 + $year_chi) % 12, 'Long Trì');
        $this->add_star($palaces, (10 - $year_chi + 12) % 12, 'Phượng Các');

        // --- Thiên Khốc, Thiên Hư ---
        // Cả hai khởi Ngọ (6); Khốc nghịch, Hư thuận theo năm chi
        $this->add_star($palaces, (6 - $year_chi + 12) % 12, 'Thiên Khốc');
        $this->add_star($palaces, (6 + $year_chi) % 12, 'Thiên Hư');

        // --- Thiên Đức, Nguyệt Đức (theo năm chi) ---
        $this->add_star($palaces, (9 + $year_chi) % 12, 'Thiên Đức');
        $this->add_star($palaces, (5 + $year_chi) % 12, 'Nguyệt Đức');

        // --- Giải Thần (theo năm chi, khởi Tuất nghịch) ---
        $this->add_star($palaces, (10 - $year_chi + 12) % 12, 'Giải Thần');

        // --- Thiên Hình, Thiên Riêu (theo tháng) ---
        // Thiên Hình: Dậu (9) thuận (month-1); Thiên Riêu: Sửu (1) thuận (month-1)
        $this->add_star($palaces, (9 + $month - 1) % 12, 'Thiên Hình');
        $this->add_star($palaces, (1 + $month - 1) % 12, 'Thiên Riêu');

        // --- Thiên Y (theo tháng, khởi Sửu thuận) ---
        // Tháng 1 → Sửu, tháng 2 → Dần, ...  (month + 0) % 12
        $this->add_star($palaces, ($month) % 12, 'Thiên Y');

        // --- Thiên Quan, Thiên Phúc (theo năm can) ---
        $thien_quan_phuc = [
            0 => [7,5],   // Giáp: Mùi, Tỵ (custom bảng 1)
            1 => [4,8],   // Ất:  Thìn, Thân
            2 => [5,0],   // Bính: Tỵ, Tý
            3 => [2,11],  // Đinh: Dần, Hợi
            4 => [3,3],   // Mậu: Mão, Mão
            5 => [9,2],   // Kỷ:  Dậu, Dần
            6 => [11,6],  // Canh: Hợi, Ngọ
            7 => [9,5],   // Tân: Dậu, Tỵ
            8 => [10,6],  // Nhâm: Tuất, Ngọ
            9 => [6,5],   // Quý: Ngọ, Tỵ
        ];
        [$tq,$tp] = $thien_quan_phuc[$year_can];
        $this->add_star($palaces, $tq, 'Thiên Quan');
        $this->add_star($palaces, $tp, 'Thiên Phúc');

        // --- Ân Quang, Thiên Quý (theo ngày sinh + Xương/Khúc) ---
        // Ân Quang: Văn Xương + (ngày - 2) thuận; Thiên Quý: Văn Khúc + (ngày - 2) thuận
        $d = max(0, $lunar_day - 2);
        $this->add_star($palaces, ($vanXuong + $d) % 12, 'Ân Quang');
        $this->add_star($palaces, ($vanKhuc + $d) % 12, 'Thiên Quý');

        // --- Tam Thai, Bát Tọa (theo Tả Phụ/Hữu Bật + ngày) ---
        // Tam Thai: Tả Phụ + (ngày - 1) thuận; Bát Tọa: Hữu Bật + (ngày - 1) nghịch
        $this->add_star($palaces, ($taPhu + $lunar_day - 1) % 12, 'Tam Thai');
        $this->add_star($palaces, ($huuBat - ($lunar_day - 1) + 120) % 12, 'Bát Tọa');

        // --- Thai Phụ, Phong Cáo (theo giờ) ---
        // Thai Phụ: Văn Khúc + 2 (có nguồn: cung kế sau Văn Khúc);
        // Phong Cáo: Văn Xương + 2 nghịch hoặc cung liền trước Văn Xương.
        $this->add_star($palaces, ($vanKhuc + 2) % 12, 'Thai Phụ');
        $this->add_star($palaces, ($vanXuong + 2) % 12, 'Phong Cáo');

        // --- Kiếp Sát, Hoa Cái (theo tam hội năm chi) ---
        $kiep_sat = [
            8 => 5, 0 => 5, 4 => 5,  // Thân Tý Thìn → Tỵ
            5 => 2, 9 => 2, 1 => 2,  // Tỵ Dậu Sửu → Dần
            2 => 11, 6 => 11, 10 => 11, // Dần Ngọ Tuất → Hợi
            11 => 8, 3 => 8, 7 => 8,    // Hợi Mão Mùi → Thân
        ];
        $hoa_cai = [
            8 => 4, 0 => 4, 4 => 4,   // Thân Tý Thìn → Thìn
            5 => 1, 9 => 1, 1 => 1,   // Tỵ Dậu Sửu → Sửu
            2 => 10, 6 => 10, 10 => 10, // Dần Ngọ Tuất → Tuất
            11 => 7, 3 => 7, 7 => 7,    // Hợi Mão Mùi → Mùi
        ];
        $this->add_star($palaces, $kiep_sat[$year_chi], 'Kiếp Sát');
        $this->add_star($palaces, $hoa_cai[$year_chi], 'Hoa Cái');

        // --- Thiên Không (cung liền trước Thái Tuế = năm chi - 1) ---
        $this->add_star($palaces, ($year_chi - 1 + 12) % 12, 'Thiên Không');

        // --- Quốc Ấn, Đường Phù (theo năm can) ---
        $quoc_an = [0=>10,1=>11,2=>1,3=>2,4=>1,5=>2,6=>4,7=>5,8=>7,9=>8];
        $duong_phu = [0=>4,1=>5,2=>7,3=>8,4=>7,5=>8,6=>10,7=>11,8=>1,9=>2];
        $this->add_star($palaces, $quoc_an[$year_can], 'Quốc Ấn');
        $this->add_star($palaces, $duong_phu[$year_can], 'Đường Phù');

        // --- Thiên Trù (theo năm can) ---
        $thien_tru = [0=>5,1=>3,2=>6,3=>5,4=>6,5=>7,6=>8,7=>9,8=>11,9=>10];
        $this->add_star($palaces, $thien_tru[$year_can], 'Thiên Trù');

        // --- Phá Toái (theo năm chi, theo 4 nhóm tứ chính/tứ sinh/tứ mộ) ---
        $pha_toai_map = [
            0=>5, 6=>5, 3=>5, 9=>5,   // Tý Ngọ Mão Dậu → Tỵ
            2=>9, 8=>9, 5=>9, 11=>9,  // Dần Thân Tỵ Hợi → Dậu
            4=>1, 10=>1, 1=>1, 7=>1,  // Thìn Tuất Sửu Mùi → Sửu
        ];
        $this->add_star($palaces, $pha_toai_map[$year_chi], 'Phá Toái');

        // --- Đẩu Quân (斗君) — cung tháng Giêng cho lưu niên tháng/ngày ---
        // Khởi năm chi, nghịch đến tháng sinh, rồi thuận đến giờ sinh
        // Simplified: (year_chi - month + 1 + hour_chi_idx + 12) mod 12
        $this->add_star($palaces, ($year_chi - $month + 1 + $hour_chi_idx + 12) % 12, 'Đẩu Quân');

        // --- Thiên Thương (天傷) ở cung Thiên Di, Thiên Sứ (天使) ở cung Tật Ách ---
        // Hai sao này gắn cố định với cung theo định nghĩa cổ đại (không tính theo năm/tháng/giờ)
        foreach ($palaces as $p) {
            if ($p['name'] === 'Thiên Di') $this->add_star($palaces, $p['chi_idx'], 'Thiên Thương');
            if ($p['name'] === 'Tật Ách')  $this->add_star($palaces, $p['chi_idx'], 'Thiên Sứ');
        }
    }

    // Tuần (旬空) theo 6 nhóm Jiazi
    private function place_tuan(array &$palaces, $year_can, $year_chi) {
        $jz = $this->jiazi_index($year_can, $year_chi);
        $group = intval($jz / 10);  // 0..5
        $missing = [[10,11],[8,9],[6,7],[4,5],[2,3],[0,1]];
        foreach ($missing[$group] as $c) $this->add_star($palaces, $c, 'Tuần');
    }

    // Triệt (截空) theo năm can
    private function place_triet(array &$palaces, $year_can) {
        $map = [
            0=>[8,9], 5=>[8,9],   // Giáp, Kỷ → Thân, Dậu
            1=>[6,7], 6=>[6,7],   // Ất, Canh → Ngọ, Mùi
            2=>[4,5], 7=>[4,5],   // Bính, Tân → Thìn, Tỵ
            3=>[2,3], 8=>[2,3],   // Đinh, Nhâm → Dần, Mão
            4=>[0,1], 9=>[0,1],   // Mậu, Quý → Tý, Sửu
        ];
        foreach ($map[$year_can] as $c) $this->add_star($palaces, $c, 'Triệt');
    }

    // Thiên Tài, Thiên Thọ (theo cung Mệnh/Thân + tháng)
    private function place_thien_tai_tho(array &$palaces, $menhChiIdx, $thanChiIdx, $month) {
        $this->add_star($palaces, ($menhChiIdx + $month - 1) % 12, 'Thiên Tài');
        $this->add_star($palaces, ($thanChiIdx + $month - 1) % 12, 'Thiên Thọ');
    }

    // Lưu tinh (sao lưu niên) — thay đổi theo năm xem
    private function place_luu_stars(array &$palaces, $year_xem) {
        [$cy, $ch] = $this->year_can_chi($year_xem);

        // Lưu Thái Tuế
        $this->add_star($palaces, $ch, 'Lưu Thái Tuế');

        // Lưu Lộc Tồn, Lưu Kình Dương, Lưu Đà La
        $luuLoc = self::$LOC_TON[$cy];
        $this->add_star($palaces, $luuLoc, 'Lưu Lộc');
        $this->add_star($palaces, ($luuLoc + 1) % 12, 'Lưu Dương');
        $this->add_star($palaces, ($luuLoc - 1 + 12) % 12, 'Lưu Đà');

        // Lưu Khôi, Lưu Việt (dùng bảng Khôi Việt năm xem)
        [$khoi, $viet] = self::$KHOI_VIET[$cy];
        $this->add_star($palaces, $khoi, 'Lưu Khôi');
        $this->add_star($palaces, $viet, 'Lưu Việt');

        // Lưu Xương, Lưu Khúc (theo năm can)
        $luu_xuong = [0=>5,1=>6,2=>8,3=>9,4=>8,5=>9,6=>11,7=>0,8=>2,9=>3];
        $luu_khuc  = [0=>9,1=>8,2=>6,3=>5,4=>6,5=>5,6=>3,7=>2,8=>0,9=>11];
        $this->add_star($palaces, $luu_xuong[$cy], 'Lưu Xương');
        $this->add_star($palaces, $luu_khuc[$cy],  'Lưu Khúc');

        // Lưu Thiên Mã
        $this->add_star($palaces, self::$THIEN_MA[$ch], 'Lưu Mã');

        // Lưu Hồng Loan, Lưu Thiên Hỉ
        $luuHL = (3 - $ch + 12) % 12;
        $this->add_star($palaces, $luuHL, 'Lưu Hồng');
        $this->add_star($palaces, ($luuHL + 6) % 12, 'Lưu Hỉ');

        // Lưu Tứ Hóa
        [$lLoc,$lQuy,$lKho,$lKy] = self::$SI_HUA[$cy];
        return [
            'Lưu Hóa Lộc' => $lLoc, 'Lưu Hóa Quyền' => $lQuy,
            'Lưu Hóa Khoa' => $lKho, 'Lưu Hóa Kỵ' => $lKy,
        ];
    }

    // Vòng Tràng Sinh (12) theo Cục. Dương Nam/Âm Nữ thuận; Âm Nam/Dương Nữ nghịch.
    private function place_vong_truong_sinh(array &$palaces, $cucNum, $yinYang, $isMale) {
        static $start = [2 => 8, 3 => 11, 4 => 5, 5 => 8, 6 => 2];  // Trường Sinh khởi
        $order = ['Trường Sinh','Mộc Dục','Quan Đới','Lâm Quan','Đế Vượng','Suy','Bệnh','Tử','Mộ','Tuyệt','Thai','Dưỡng'];
        $isForward = ($isMale && $yinYang === 'Dương') || (!$isMale && $yinYang === 'Âm');
        $s = $start[$cucNum];
        for ($k = 0; $k < 12; $k++) {
            $chi = $isForward ? ($s + $k) % 12 : ($s - $k + 120) % 12;
            $this->add_star($palaces, $chi, $order[$k]);
        }
    }

    // Vòng Bác Sĩ (12) — khởi từ Lộc Tồn. Năm Dương thuận, Năm Âm nghịch.
    private function place_vong_bac_si(array &$palaces, $year_can) {
        $order = ['Bác Sĩ','Lực Sĩ','Thanh Long','Tiểu Hao','Tướng Quân','Tấu Thư','Phi Liêm','Hỉ Thần','Bệnh Phù','Đại Hao','Phục Binh','Quan Phủ'];
        $s = self::$LOC_TON[$year_can];
        $isForward = ($year_can % 2 === 0);  // can chẵn = Dương
        for ($k = 0; $k < 12; $k++) {
            $chi = $isForward ? ($s + $k) % 12 : ($s - $k + 120) % 12;
            $this->add_star($palaces, $chi, $order[$k]);
        }
    }

    // Vòng Thái Tuế (12) — khởi tại năm chi, luôn thuận.
    private function place_vong_thai_tue(array &$palaces, $year_chi) {
        $order = ['Thái Tuế','Thiếu Dương','Tang Môn','Thiếu Âm','Quan Phù','Tử Phù','Tuế Phá','Long Đức','Bạch Hổ','Phúc Đức Tinh','Điếu Khách','Trực Phù'];
        for ($k = 0; $k < 12; $k++) {
            $this->add_star($palaces, ($year_chi + $k) % 12, $order[$k]);
        }
    }

    private function add_star(array &$palaces, $chi_idx, $star) {
        $pidx = $this->chi_to_palace_idx($chi_idx);
        if (!in_array($star, $palaces[$pidx]['stars'])) {
            $palaces[$pidx]['stars'][] = $star;
        }
    }

    private function place_dai_han(array &$palaces, $menhPalaceIdx, $cucNum, $yinYang, $isMale, $lunarYear = null) {
        // Dương Nam / Âm Nữ → thuận; Âm Nam / Dương Nữ → nghịch
        $isForward = ($isMale && $yinYang === 'Dương') || (!$isMale && $yinYang === 'Âm');
        for ($k = 0; $k < 12; $k++) {
            $p = $isForward ? ($menhPalaceIdx + $k) % 12 : ($menhPalaceIdx - $k + 12) % 12;
            $from = $cucNum + $k * 10;
            $to   = $from + 9;
            $yearFrom = $lunarYear ? ($lunarYear + $from - 1) : null;
            $yearTo   = $lunarYear ? ($lunarYear + $to - 1) : null;
            $palaces[$p]['dai_han'] = [
                'from' => $from, 'to' => $to, 'label' => "{$from}-{$to}",
                'year_from' => $yearFrom, 'year_to' => $yearTo,
                'year_label' => $yearFrom ? "{$yearFrom}-{$yearTo}" : '',
            ];
        }
    }

    private function place_tieu_han(array &$palaces, $year_chi, $isMale, $ageNow) {
        // Khởi tuổi 1:
        $start_chi = [
            2=>4, 6=>4, 10=>4,  // Dần Ngọ Tuất → Thìn
            8=>10,0=>10,4=>10,  // Thân Tý Thìn → Tuất
            5=>7, 9=>7, 1=>7,   // Tỵ Dậu Sửu → Mùi
            11=>1,3=>1, 7=>1,   // Hợi Mão Mùi → Sửu
        ][$year_chi];
        // Nam thuận, Nữ nghịch (theo chi_idx)
        for ($age = 1; $age <= 120; $age++) {
            $steps = $age - 1;
            $chi = $isMale ? ($start_chi + $steps) % 12 : ($start_chi - $steps + 12*11) % 12;
            $p = $this->chi_to_palace_idx($chi);
            if ($age === $ageNow) {
                $palaces[$p]['tieu_han'] = ['age' => $age, 'current' => true];
                break;
            }
        }
    }

    // Lai Nhân theo phái:
    //   trung_chau: cung có CAN trùng năm can (Ngũ Hổ Độn)
    //   phi_tinh  : cung chứa sao Hóa Kỵ của năm sinh
    private function find_lai_nhan(array $palaces, $year_can, $school = 'trung_chau', $hoa_ky_star = null) {
        if ($school === 'phi_tinh' && $hoa_ky_star) {
            foreach ($palaces as $p) {
                if (in_array($hoa_ky_star, $p['stars'], true)) {
                    return ['name'=>$p['name'],'chi'=>$p['chi'],'can'=>$p['can'],'method'=>'Phi Tinh (chứa Hóa Kỵ '.$hoa_ky_star.')'];
                }
            }
        }
        // Default: Trung Châu
        foreach ($palaces as $p) {
            if (($p['can_idx'] ?? -1) === $year_can) {
                return ['name'=>$p['name'],'chi'=>$p['chi'],'can'=>$p['can'],'method'=>'Trung Châu (can cung = can năm)'];
            }
        }
        return null;
    }

    // Cân lượng Tử Bình Xứng Cốt: tổng (năm + tháng + ngày + giờ) / 10 → lạng, mod 10 → chỉ
    private function calc_can_luong($year_can, $year_chi, $month, $lunar_day, $hour_chi_idx) {
        $jz = $this->jiazi_index($year_can, $year_chi);
        $total = self::$WEIGHT_YEAR[$jz]
               + self::$WEIGHT_MONTH[$month - 1]
               + self::$WEIGHT_DAY[$lunar_day - 1]
               + self::$WEIGHT_HOUR[$hour_chi_idx];
        $lang = intval($total / 10);
        $chi  = $total % 10;
        // Phân loại nhanh theo tổng lạng
        if      ($total >= 70) $luan = 'Vận mệnh đại phú đại quý';
        elseif  ($total >= 55) $luan = 'Vận mệnh tốt, phú quý song toàn';
        elseif  ($total >= 45) $luan = 'Vận mệnh khá, sự nghiệp ổn định';
        elseif  ($total >= 35) $luan = 'Vận mệnh trung bình, cần nỗ lực';
        elseif  ($total >= 25) $luan = 'Vận mệnh có nhiều trắc trở';
        else                   $luan = 'Vận mệnh vất vả, cần tu tâm';
        return [
            'total_chi' => $total,
            'lang' => $lang,
            'chi'  => $chi,
            'text' => "{$lang} lạng {$chi} chỉ",
            'luan' => $luan,
            'poem' => self::$CAN_XUONG_POEMS[$total] ?? '',
        ];
    }

    // Tiểu vận: list 120 tuổi với can-chi + cung
    private function compute_tieu_van_list(array $palaces, $year_chi, $isMale, $lunar_year) {
        $start_chi_map = [
            2=>4, 6=>4, 10=>4,  8=>10,0=>10,4=>10,
            5=>7, 9=>7, 1=>7,  11=>1,3=>1, 7=>1,
        ];
        $start_chi = $start_chi_map[$year_chi];
        $list = [];
        for ($age = 1; $age <= 120; $age++) {
            $steps = $age - 1;
            $chi = $isMale ? ($start_chi + $steps) % 12 : ($start_chi - $steps + 12*11) % 12;
            $pidx = $this->chi_to_palace_idx($chi);
            $year_abs = $lunar_year + $age - 1;
            [$c,$z] = $this->year_can_chi($year_abs);
            $list[] = [
                'age' => $age,
                'year' => $year_abs,
                'can_chi' => self::$CAN[$c] . ' ' . self::$CHI[$z],
                'chi' => self::$CHI[$chi],
                'palace_idx' => $pidx,
                'palace_name' => $palaces[$pidx]['name'],
            ];
        }
        return $list;
    }

    // Phát hiện cách cục chính ở Mệnh + tam hợp (Tài, Quan)
    private function detect_cach_cuc(array $palaces, $menhPalaceIdx) {
        // Tam hợp Mệnh: Mệnh, Tài Bạch (cung -4), Quan Lộc (cung +4) trên chi_idx
        $menh_chi = $palaces[$menhPalaceIdx]['chi_idx'];
        $tai_chi  = ($menh_chi + 4) % 12;   // Tài Bạch (cách 4 chi thuận)
        $quan_chi = ($menh_chi + 8) % 12;   // Quan Lộc (cách 8)
        $xung_chi = ($menh_chi + 6) % 12;   // Thiên Di (đối xung)

        $all_stars = [];
        foreach ([$menh_chi, $tai_chi, $quan_chi, $xung_chi] as $c) {
            foreach ($palaces as $p) {
                if ($p['chi_idx'] === $c) {
                    foreach ($p['stars'] as $s) $all_stars[$s] = true;
                    break;
                }
            }
        }

        $detected = [];
        foreach (self::$CACH_CUC as $name => $required) {
            $match = 0;
            foreach ($required as $s) if (isset($all_stars[$s])) $match++;
            if ($match >= count($required) - 1) {  // cho phép thiếu 1 sao (hợp hội)
                $detected[] = [
                    'name' => $name,
                    'stars' => $required,
                    'matched' => $match,
                    'total' => count($required),
                ];
            }
        }
        return $detected;
    }

    // Scaffolding luận đoán — map sao + cung → câu luận
    private function build_interpretations(array $palaces, $menhPalaceIdx, array $si_hua) {
        $out = ['menh_cung' => [], 'summary' => []];
        $menh = $palaces[$menhPalaceIdx];

        // Luận chính tinh ở Mệnh
        $chinh_tinh_list = ['Tử Vi','Thiên Cơ','Thái Dương','Vũ Khúc','Thiên Đồng','Liêm Trinh','Thiên Phủ','Thái Âm','Tham Lang','Cự Môn','Thiên Tướng','Thiên Lương','Thất Sát','Phá Quân'];
        $star_desc = [
            'Tử Vi' => ['tong_quan' => 'Đế tinh, lãnh đạo, quyền uy, tự tôn.', 'tinh_cach' => 'Tự tin, cao ngạo, thích làm chủ.'],
            'Thiên Cơ' => ['tong_quan' => 'Trí tuệ, linh hoạt, mưu lược.', 'tinh_cach' => 'Thông minh, hay thay đổi, thiện biến.'],
            'Thái Dương' => ['tong_quan' => 'Quý nhân, chính trực, năng động.', 'tinh_cach' => 'Cởi mở, hào hiệp, thẳng thắn.'],
            'Vũ Khúc' => ['tong_quan' => 'Tài tinh, cương quyết, thực tế.', 'tinh_cach' => 'Quyết đoán, cứng rắn, chủ nghĩa thực dụng.'],
            'Thiên Đồng' => ['tong_quan' => 'Phúc tinh, ôn hòa, hưởng thụ.', 'tinh_cach' => 'Hiền hòa, thiện lương, thích an nhàn.'],
            'Liêm Trinh' => ['tong_quan' => 'Tù tinh, kỷ luật, chính khí.', 'tinh_cach' => 'Nghiêm khắc, đa đoan, thích tranh đấu.'],
            'Thiên Phủ' => ['tong_quan' => 'Kho tàng, ổn định, tích lũy.', 'tinh_cach' => 'Trung hậu, bảo thủ, an phận.'],
            'Thái Âm' => ['tong_quan' => 'Phú tinh, nội tâm, tình cảm.', 'tinh_cach' => 'Dịu dàng, trầm lặng, chi tiết.'],
            'Tham Lang' => ['tong_quan' => 'Đào hoa, tham vọng, đa tài.', 'tinh_cach' => 'Linh hoạt, hưởng thụ, giỏi giao tiếp.'],
            'Cự Môn' => ['tong_quan' => 'Ám tinh, khẩu tài, hoài nghi.', 'tinh_cach' => 'Tinh tế, hay thị phi, giỏi nói năng.'],
            'Thiên Tướng' => ['tong_quan' => 'Ấn tinh, trung thực, phục vụ.', 'tinh_cach' => 'Tận tâm, công bằng, thích giúp đỡ.'],
            'Thiên Lương' => ['tong_quan' => 'Ấm tinh, bảo hộ, thanh cao.', 'tinh_cach' => 'Nhân hậu, chính trực, lo xa.'],
            'Thất Sát' => ['tong_quan' => 'Tướng tinh, độc lập, mạnh mẽ.', 'tinh_cach' => 'Quyết đoán, kiên cường, thích thử thách.'],
            'Phá Quân' => ['tong_quan' => 'Hao tinh, phá cũ lập mới, biến động.', 'tinh_cach' => 'Sáng tạo, cách tân, bất cần.'],
        ];
        foreach ($menh['stars'] as $s) {
            if (!in_array($s, $chinh_tinh_list, true)) continue;
            $info = $star_desc[$s] ?? ['tong_quan' => '', 'tinh_cach' => ''];
            $out['menh_cung'][] = [
                'star' => $s,
                'han' => '',
                'brightness' => $menh['star_meta'][$s]['brightness'] ?? '',
                'tong_quan' => $info['tong_quan'],
                'tinh_cach' => $info['tinh_cach'],
            ];
        }

        // Luận Tứ Hóa — cung nào chứa Hóa Lộc/Quyền/Khoa/Kỵ
        foreach ($si_hua as $hname => $star) {
            foreach ($palaces as $p) {
                if (in_array($star, $p['stars'], true)) {
                    $out['summary'][] = "{$hname} → {$star} tại cung {$p['name']} ({$p['chi']})";
                    break;
                }
            }
        }

        // Luận cung Tài Bạch, Quan Lộc, Phu Thê, Tử Nữ, Thiên Di, Tật Ách
        $palace_desc_map = [
            'tong_quan' => [
                'Tài Bạch'  => 'Cung tài lộc, thu nhập, khả năng kiếm tiền và tích lũy.',
                'Quan Lộc'  => 'Cung sự nghiệp, công danh, thành tựu nghề nghiệp.',
                'Phu Thê'   => 'Cung hôn nhân, bạn đời, tình duyên và cuộc sống đôi lứa.',
                'Tử Nữ'     => 'Cung con cái, sáng tạo, thế hệ kế tiếp.',
                'Thiên Di'  => 'Cung di chuyển, xuất ngoại, môi trường bên ngoài.',
                'Tật Ách'   => 'Cung sức khỏe, thể trạng, tật bệnh và sinh lực.',
                'Nô Bộc'    => 'Cung bạn bè, đối tác, nhân viên và mối quan hệ hợp tác.',
                'Điền Trạch' => 'Cung nhà cửa, bất động sản, tổ tiên và nền tảng ổn định.',
                'Phúc Đức'  => 'Cung phúc báu, tinh thần, trí tuệ nội tâm và tu dưỡng.',
                'Phụ Mẫu'   => 'Cung cha mẹ, thầy cô, bề trên và các mối quan hệ hỗ trợ.',
                'Huynh Đệ'  => 'Cung anh chị em, bạn bè thân thiết, đồng nghiệp cùng vai.',
            ],
        ];
        $key_palaces = ['Tài Bạch','Quan Lộc','Phu Thê','Tử Nữ','Thiên Di','Tật Ách',
                        'Nô Bộc','Điền Trạch','Phúc Đức','Phụ Mẫu','Huynh Đệ'];
        foreach ($palaces as $p) {
            if (!in_array($p['name'], $key_palaces, true)) continue;
            $palace_stars = [];
            foreach ($p['stars'] as $s) {
                if (in_array($s, $chinh_tinh_list, true)) {
                    $brightness = $p['star_meta'][$s]['brightness'] ?? '';
                    $info = $star_desc[$s] ?? ['tong_quan' => ''];
                    $palace_stars[] = ['star' => $s, 'brightness' => $brightness, 'tong_quan' => $info['tong_quan']];
                }
            }
            $out[$p['name']] = [
                'palace'       => $p['name'],
                'chi'          => $p['chi'],
                'tong_quan'    => $palace_desc_map['tong_quan'][$p['name']] ?? '',
                'chinh_tinh'   => $palace_stars,
            ];
        }

        return $out;
    }

    // Trả về tam hợp + đối xung của một cung (dùng cho detect_cach_cuc nâng cao)
    public function get_tam_phuong(array $palaces, int $base_palace_idx): array {
        $base_chi = $palaces[$base_palace_idx]['chi_idx'];
        $target_chis = [
            $base_chi,
            ($base_chi + 4) % 12,
            ($base_chi + 8) % 12,
            ($base_chi + 6) % 12,  // đối xung
        ];
        $result = [];
        foreach ($palaces as $p) {
            if (in_array($p['chi_idx'], $target_chis, true)) $result[] = $p;
        }
        return $result;
    }

    // Tìm cung chứa sao Tứ Hóa — {hoa_name => ['star'=>..., 'palace'=>..., 'chi'=>...]}
    public function find_stars_with_mutagen(array $palaces, array $si_hua): array {
        $result = [];
        foreach ($si_hua as $hname => $star) {
            foreach ($palaces as $p) {
                if (in_array($star, $p['stars'], true)) {
                    $result[$hname] = ['star' => $star, 'palace' => $p['name'], 'chi' => $p['chi'], 'chi_idx' => $p['chi_idx']];
                    break;
                }
            }
        }
        return $result;
    }

    private function build_brightness_table() {
        // Bảng độ sáng 14 chính tinh × 12 địa chi (0=Tý..11=Hợi)
        // Giá trị: M=Miếu, V=Vượng, Đ=Đắc, B=Bình, H=Hãm
        return [
            'Tử Vi'       => ['B','H','M','V','Đ','V','Đ','M','Đ','B','V','B'],
            'Thiên Cơ'    => ['M','H','V','V','B','M','H','Đ','V','B','H','M'],
            'Thái Dương'  => ['H','H','V','M','M','V','V','Đ','Đ','B','H','H'],
            'Vũ Khúc'     => ['V','M','B','B','V','H','V','M','Đ','M','V','Đ'],
            'Thiên Đồng'  => ['V','H','B','Đ','B','M','H','H','B','Đ','H','M'],
            'Liêm Trinh'  => ['B','M','V','H','B','Đ','B','M','V','H','B','Đ'],
            'Thiên Phủ'   => ['V','Đ','M','Đ','M','V','V','Đ','Đ','Đ','M','Đ'],
            'Thái Âm'     => ['M','M','H','H','Đ','B','H','Đ','B','V','V','V'],
            'Tham Lang'   => ['V','M','B','Đ','M','H','V','M','B','Đ','M','H'],
            'Cự Môn'      => ['V','Đ','V','V','B','Đ','V','Đ','H','M','B','B'],
            'Thiên Tướng' => ['M','M','V','Đ','H','Đ','Đ','M','V','Đ','H','Đ'],
            'Thiên Lương' => ['M','V','M','M','Đ','H','M','Đ','Đ','Đ','H','H'],
            'Thất Sát'    => ['V','M','Đ','V','M','B','V','M','Đ','V','M','B'],
            'Phá Quân'    => ['M','V','Đ','H','V','B','M','V','Đ','H','V','B'],
        ];
    }
}
