<?php

namespace Database\Seeders;

use App\Models\Chapter;
use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Learning\PaperService;
use App\Support\OwnerContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 初级会计 · 2027 年度财政部正式考试大纲升级 Seeder（幂等、非破坏性）：
 * - 可重复执行，不删除任何已有题目或作答记录；
 * - 按 2027 年官方大纲与教材实际章节重写为 19 章（《初级会计实务》11 章 + 《经济法基础》8 章），
 *   替代早期 6 章整合结构，并迁移全部旧知识点与题目关联；
 * - 导入 2027 新题（按题干去重），2027 题池充足支撑标准卷/模拟考 100% 抽 2027 题；
 * - 原位更新 6 张官方展示卷（2025/2026/2027 × 摸底诊断/标准模拟），标题与 05_accounting.php 保持一致。
 *
 * 单独执行：php artisan db:seed --class=JuniorAccounting2027Seeder --force
 */
class JuniorAccounting2027Seeder extends Seeder
{
    /** 早期 6 章整合结构（仅用于识别旧库并追加历史数据，随后迁移到 19 章实际结构） */
    private const LEGACY_CHAPTER_ORDER = [
        '第1章 会计概述与会计基础',
        '第2章 资产',
        '第3章 负债与所有者权益',
        '第4章 收入、费用和利润',
        '第5章 财务报表与成本核算',
        '第6章 经济法基础',
    ];

    /** 2027 年官方大纲与教材实际章节：初级会计实务 11 章 + 经济法基础 8 章 = 19 章 */
    private const CHAPTERS = [
        '初级会计实务 · 第1章 总论' => '对应 2027 年《初级会计实务》教材第一章：会计基本理论（职能、目标、假设、权责发生制、信息质量要求）、会计人员职业道德规范与会计准则制度体系概述。',
        '初级会计实务 · 第2章 会计基础' => '对应教材第二章：会计核算的基本要求（2027 新增）、会计要素与会计等式、会计科目与账户、借贷记账法、会计凭证与会计账簿、账务处理程序、财产清查与会计信息化。',
        '初级会计实务 · 第3章 资产' => '对应教材第三章：货币资金、交易性金融资产、应收及预付款项、存货（含存货期末计量方法）、长期股权投资、固定资产、无形资产与长期待摊费用；已删除投资性房地产。',
        '初级会计实务 · 第4章 负债' => '对应教材第四章：短期借款、应付及预收款项、应付职工薪酬（短期薪酬、离职后福利、辞退福利和其他长期职工福利）、应交税费、应付股利及其他应付款、长期借款与长期应付款；已删除应付债券。',
        '初级会计实务 · 第5章 所有者权益' => '对应教材第五章：所有者权益概述、实收资本（股本）与其他权益工具、资本公积与其他综合收益、留存收益。',
        '初级会计实务 · 第6章 收入' => '对应教材第六章：收入的确认与计量（五步法）、销售商品收入、合同成本。',
        '初级会计实务 · 第7章 费用' => '对应教材第七章：费用概述与营业成本、税金及附加、期间费用。',
        '初级会计实务 · 第8章 利润' => '对应教材第八章：营业外收支与利润总额、所得税费用、本年利润结转。',
        '初级会计实务 · 第9章 财务报告' => '对应教材第九章：资产负债表、利润表、现金流量表、所有者权益变动表与财务报表附注（2027 年暂未引入新列报准则）。',
        '初级会计实务 · 第10章 产品成本核算' => '对应教材第十章：产品成本核算概述、要素费用与辅助生产费用分配、完工产品与在产品成本分配及成本计算方法。',
        '初级会计实务 · 第11章 政府会计基础' => '对应教材第十一章：政府会计概述、政府单位会计核算（预算会计与财务会计适度分离又相互衔接）。',
        '经济法基础 · 第1章 总论' => '对应 2027 年《经济法基础》教材第一章：法律基础、法律主体、法律责任（已删除「法的本质与特征」）。',
        '经济法基础 · 第2章 会计法律制度' => '对应教材第二章：会计法律制度概述、会计核算与监督、会计机构与会计人员、会计档案管理。',
        '经济法基础 · 第3章 支付结算法律制度' => '对应教材第三章：支付结算概述、银行结算账户、票据法律制度等。',
        '经济法基础 · 第4章 税法概述及货物和劳务税法律制度' => '对应教材第四章：税法概述、增值税与消费税法律制度（增值税法口径）、城市维护建设税与教育费附加。',
        '经济法基础 · 第5章 所得税法律制度' => '对应教材第五章：企业所得税法律制度与个人所得税法律制度（已删除「个人所得税所得来源的确定」）。',
        '经济法基础 · 第6章 财产和行为税法律制度' => '对应教材第六章：房产税、契税、土地增值税、印花税与其他财产行为税法律制度。',
        '经济法基础 · 第7章 税收征管法律制度' => '对应教材第七章：税收征管概述与税务管理、税款征收与税务检查、税务行政复议与法律责任；新增「税收征管数字化」。',
        '经济法基础 · 第8章 劳动合同与社会保险法律制度' => '对应教材第八章：劳动合同法律制度与社会保险法律制度。',
    ];

    /** 新结构知识点：[章节, 重要度, 概要] */
    private const KP_SPECS = [
        // 初级会计实务 · 第1章 总论
        '会计基本理论与信息质量要求' => ['初级会计实务 · 第1章 总论', 3, '会计的概念、职能（核算与监督）与目标；会计基本假设（会计主体、持续经营、会计分期、货币计量）；权责发生制与收付实现制；可靠性、相关性、可理解性、可比性、实质重于形式、重要性、谨慎性、及时性等会计信息质量要求。'],
        '会计人员职业道德规范与会计准则体系' => ['初级会计实务 · 第1章 总论', 2, '会计人员职业道德规范（爱岗敬业、诚实守信、廉洁自律、客观公正、坚持准则、提高技能、参与管理、强化服务）；企业会计准则体系（基本准则、具体准则、应用指南、解释）与政府会计准则制度体系概述。'],
        // 初级会计实务 · 第2章 会计基础
        '会计核算的基本要求' => ['初级会计实务 · 第2章 会计基础', 3, '依法建账与依法核算、以实际发生的经济业务为依据、保证会计资料真实完整、会计核算内容与方法合规、会计期间与记账本位币等 2027 年大纲新增「会计核算的基本要求」。'],
        '会计要素与会计等式' => ['初级会计实务 · 第2章 会计基础', 3, '资产、负债、所有者权益、收入、费用、利润六大会计要素的定义与确认条件；历史成本、重置成本、可变现净值、现值、公允价值等计量属性；经济业务对会计等式的影响。'],
        '借贷记账法与会计科目' => ['初级会计实务 · 第2章 会计基础', 3, '会计科目分类与设置、账户分类与结构；复式记账原理与借贷记账法记账规则、账户对应关系与会计分录编制、试算平衡及其局限性。'],
        '会计凭证与会计账簿' => ['初级会计实务 · 第2章 会计基础', 2, '原始凭证与记账凭证的种类、填制与审核（含金额错误更正）、保管；会计账簿分类、登记规则与错账更正方法（划线更正、红字更正、补充登记）。'],
        '账务处理程序与财产清查' => ['初级会计实务 · 第2章 会计基础', 3, '记账凭证、汇总记账凭证、科目汇总表三种账务处理程序的特点与区别；财产清查种类、货币资金/实物资产/往来款项清查方法及盘盈盘亏处理。'],
        '会计信息化' => ['初级会计实务 · 第2章 会计基础', 2, '单位会计信息化建设要求与会计数据处理、应用（会计软件、电子会计凭证与电子档案等）。'],
        // 初级会计实务 · 第3章 资产
        '货币资金' => ['初级会计实务 · 第3章 资产', 3, '库存现金管理制度与账务处理；银行存款核算与银行存款余额调节表（未达账项，只用于核对不能据以调账）；其他货币资金核算。'],
        '交易性金融资产与应收及预付款项' => ['初级会计实务 · 第3章 资产', 2, '金融资产分类与交易性金融资产取得、持有（公允价值变动）、出售核算；应收票据、应收账款、预付账款、应收股利利息、其他应收款及应收款项减值（坏账准备）。'],
        '存货的确认与计量' => ['初级会计实务 · 第3章 资产', 3, '存货定义与核算范围；取得成本确定；发出存货计价（先进先出、加权平均、个别计价）；原材料、包装物、低值易耗品、委托加工物资、库存商品核算；存货清查及 2027 大纲资产调整范围。'],
        '存货期末计量方法' => ['初级会计实务 · 第3章 资产', 3, '资产负债表日存货按成本与可变现净值孰低计量；可变现净值确定；存货跌价准备计提、转回与结转（2027 大纲由存货减值账务处理调整而来）。'],
        '固定资产' => ['初级会计实务 · 第3章 资产', 3, '固定资产定义与特征、初始计量；折旧方法（年限平均法、工作量法、双倍余额递减法、年数总和法）与后续支出（资本化/费用化）；处置核算。'],
        '无形资产' => ['初级会计实务 · 第3章 资产', 2, '无形资产确认与初始计量（外购、自行研发研究阶段费用化/开发阶段资本化）；使用寿命与摊销（当月增加当月摊销）；处置与减值。'],
        '长期股权投资' => ['初级会计实务 · 第3章 资产', 2, '长期股权投资核算范围与初始计量；成本法（对子公司个别报表）与权益法（合营、联营及宣告现金股利等）后续计量。'],
        '长期待摊费用' => ['初级会计实务 · 第3章 资产', 2, '长期待摊费用的内容（经营租入固定资产改良支出等）、摊销期限与账务处理，资产负债表列示。'],
        // 初级会计实务 · 第4章 负债
        '短期借款与长期借款' => ['初级会计实务 · 第4章 负债', 2, '短期借款取得、计提利息与归还核算；长期借款借入、利息资本化与费用化、归还核算（2027 大纲已删除应付债券）。'],
        '应付及预收款项与其他应付款' => ['初级会计实务 · 第4章 负债', 3, '应付账款、应付票据（到期无力支付转应付账款）、合同负债（预收款项）、应付利息、应付股利及其他应付款核算；2027 大纲负债核算范围调整。'],
        '短期薪酬的账务处理' => ['初级会计实务 · 第4章 负债', 3, '职工薪酬核算范围；短期薪酬（工资、职工福利费、非货币性福利、社会保险费与住房公积金等）确认与分配账务处理。'],
        '离职后福利的账务处理' => ['初级会计实务 · 第4章 负债', 2, '设定提存计划（基本养老保险、失业保险等）与设定受益计划的确认与计量；计提单位承担部分并计入成本费用。'],
        '辞退福利和其他长期职工福利' => ['初级会计实务 · 第4章 负债', 1, '辞退福利确认条件与一次性离职补偿账务处理（计入管理费用，不资本化）；其他长期职工福利核算。'],
        '应交税费' => ['初级会计实务 · 第4章 负债', 2, '应交增值税（销项、进项、转出等）、应交消费税的账务处理；其他应交税费通过「应交税费」科目核算的会计处理。'],
        // 初级会计实务 · 第5章 所有者权益
        '所有者权益概述' => ['初级会计实务 · 第5章 所有者权益', 2, '所有者权益的定义、特征与构成（实收资本、其他权益工具、资本公积、其他综合收益、留存收益）；所有者权益与负债的区别。'],
        '实收资本（股本）与其他权益工具' => ['初级会计实务 · 第5章 所有者权益', 3, '有限责任公司实收资本与股份有限公司股本核算；回购并注销股票（高于/低于面值差额处理）；其他权益工具核算。'],
        '资本公积与其他综合收益' => ['初级会计实务 · 第5章 所有者权益', 2, '资本公积（资本溢价/股本溢价）来源与转增资本处理；其他综合收益定义、分类与账务处理。'],
        '留存收益' => ['初级会计实务 · 第5章 所有者权益', 3, '留存收益构成；法定公积金提取比例（税后利润 10%）与使用；未分配利润形成、分配与结转。'],
        // 初级会计实务 · 第6章 收入
        '收入的确认与计量（五步法）' => ['初级会计实务 · 第6章 收入', 3, '收入准则「五步法」：识别合同、识别履约义务、确定交易价格、分摊交易价格、履行履约义务时确认收入；单项/多项履约义务与时段/时点确认。'],
        '销售商品收入' => ['初级会计实务 · 第6章 收入', 3, '销售商品收入确认时点（控制权转移、委托代销等）；商业折扣、现金折扣与销售折让处理；保证类质量保证（预计负债）核算。'],
        '合同成本' => ['初级会计实务 · 第6章 收入', 2, '合同取得成本（增量成本，如销售佣金）与合同履约成本的确认、摊销与减值；摊销期超过一年的资本化处理。'],
        // 初级会计实务 · 第7章 费用
        '费用概述与营业成本' => ['初级会计实务 · 第7章 费用', 2, '费用的定义、特征与确认条件；营业成本（主营业务成本、其他业务成本）核算内容；税金及附加（消费税、城建税、房产税、印花税等）核算。'],
        '期间费用' => ['初级会计实务 · 第7章 费用', 2, '销售费用、管理费用、财务费用的核算范围与账务处理；期间费用计入当期损益。'],
        // 初级会计实务 · 第8章 利润
        '营业外收支与利润总额' => ['初级会计实务 · 第8章 利润', 3, '营业利润、利润总额、净利润的计算；营业外收入与营业外支出（非流动资产毁损报废、税收滞纳金、捐赠等）核算。'],
        '所得税费用' => ['初级会计实务 · 第8章 利润', 3, '当期应交所得税计算（应纳税所得额调整）；递延所得税资产/负债与暂时性差异；所得税费用构成与计提分录。'],
        // 初级会计实务 · 第9章 财务报告
        '资产负债表' => ['初级会计实务 · 第9章 财务报告', 3, '资产负债表结构、编制依据（资产=负债+所有者权益）与项目填列方法（货币资金、应付账款等）。'],
        '利润表与现金流量表' => ['初级会计实务 · 第9章 财务报告', 3, '利润表结构（营业利润、利润总额、净利润）与编制；现金流量表三大活动分类与编制要点；2027 大纲暂未引入新列报准则。'],
        '所有者权益变动表' => ['初级会计实务 · 第9章 财务报告', 2, '所有者权益变动表的结构与单独列示项目（综合收益总额、所有者投入与减少资本、利润分配等）。'],
        '财务报表附注' => ['初级会计实务 · 第9章 财务报告', 1, '附注的作用、披露内容（会计政策、会计估计、重要项目说明、或有事项等）与披露要求。'],
        // 初级会计实务 · 第10章 产品成本核算
        '产品成本核算概述' => ['初级会计实务 · 第10章 产品成本核算', 2, '产品成本核算对象、成本项目（直接材料、直接人工、制造费用）与基本程序；不属于产品成本项目的区分。'],
        '要素费用与辅助生产费用分配' => ['初级会计实务 · 第10章 产品成本核算', 2, '材料、人工、制造费用等要素费用归集与分配；辅助生产费用分配方法（直接分配法不考虑辅助车间交互、交互分配法、计划成本分配法、顺序分配法、代数分配法）。'],
        '完工产品与在产品成本分配及成本计算方法' => ['初级会计实务 · 第10章 产品成本核算', 2, '约当产量比例法、定额比例法、在产品按定额成本计价法等；品种法、分批法、分步法适用范围与特点。'],
        // 初级会计实务 · 第11章 政府会计基础
        '政府会计概述' => ['初级会计实务 · 第11章 政府会计基础', 3, '政府会计标准体系与「预算会计与财务会计适度分离又相互衔接」的核算模式；政府决算报告（收付实现制）与政府财务报告（权责发生制）。'],
        '政府单位会计核算' => ['初级会计实务 · 第11章 政府会计基础', 3, '政府预算会计要素（预算收入、预算支出、预算结余）与财务会计要素（资产、负债、净资产、收入、费用）；常见业务账务处理。'],
        // 经济法基础 · 第1章 总论
        '法律基础' => ['经济法基础 · 第1章 总论', 3, '法的分类与渊源、法律部门与法律体系、法律关系（主体、内容、客体）、法律事实（事件与行为）；2027 大纲已删除「法的本质与特征」。'],
        '法律主体' => ['经济法基础 · 第1章 总论', 3, '自然人、法人、非法人组织的法律主体资格；自然人民事行为能力分类（完全、限制、无民事行为能力）与刑事责任年龄。'],
        '法律责任' => ['经济法基础 · 第1章 总论', 2, '民事责任、行政责任（行政处罚与行政处分）、刑事责任的概念与分类；常见行政处罚措施。'],
        // 经济法基础 · 第2章 会计法律制度
        '会计法律制度概述与会计档案管理' => ['经济法基础 · 第2章 会计法律制度', 2, '会计法律制度的构成、会计法适用范围与工作管理体制；会计核算与监督；会计档案范围、保管期限（凭证账簿 30 年、年度财务报告永久）与销毁。'],
        '会计机构与会计人员' => ['经济法基础 · 第2章 会计法律制度', 2, '会计机构设置与代理记账；会计岗位设置与不相容职务分离（出纳不得兼任稽核、会计档案保管和收入支出费用债权债务账目登记）；会计人员交接与监交。'],
        // 经济法基础 · 第3章 支付结算法律制度
        '支付结算概述与银行结算账户' => ['经济法基础 · 第3章 支付结算法律制度', 3, '支付结算原则与办理渠道；银行结算账户分类与使用（基本存款账户办理日常资金收付与工资奖金现金支取等）；支付结算纪律。'],
        '票据法律制度' => ['经济法基础 · 第3章 支付结算法律制度', 3, '票据种类（汇票、本票、支票）；票据记载事项与附条件记载效力；提示付款期限（支票 10 日、银行本票最长 2 个月等）；承兑与追索。'],
        // 经济法基础 · 第4章 税法概述及货物和劳务税法律制度
        '增值税与消费税' => ['经济法基础 · 第4章 税法概述及货物和劳务税法律制度', 3, '增值税纳税人、征税范围、视同应税交易（2027 大纲按《增值税法》口径）、税率与征收率、数电发票；消费税税目、税率与计税依据。'],
        '城市维护建设税与教育费附加' => ['经济法基础 · 第4章 税法概述及货物和劳务税法律制度', 2, '城市维护建设税纳税人、计税依据与税率（市区 7%、县城建制镇 5%、其他 1%）；教育费附加征收比率与计算。'],
        // 经济法基础 · 第5章 所得税法律制度
        '企业所得税法律制度' => ['经济法基础 · 第5章 所得税法律制度', 3, '企业所得税纳税人、税率（一般 25%）、应纳税所得额与税前扣除限额、不得扣除项目、免税收入与税收优惠。'],
        '个人所得税法律制度' => ['经济法基础 · 第5章 所得税法律制度', 2, '个人所得税应税所得项目与综合所得（工资薪金、劳务报酬、稿酬、特许权使用费）、专项附加扣除、税率与减按 70% 计入收入额规定（2027 大纲删除所得来源确定）。'],
        // 经济法基础 · 第6章 财产和行为税法律制度
        '房产税与契税' => ['经济法基础 · 第6章 财产和行为税法律制度', 3, '房产税征税范围（城市、县城、建制镇、工矿区，不含农村）、计税依据与税率；契税纳税人与征税范围、计税依据与优惠。'],
        '土地增值税' => ['经济法基础 · 第6章 财产和行为税法律制度', 2, '土地增值税征税范围（转让国有土地使用权、地上建筑物及附着物）、四级超率累进税率与扣除项目。'],
        '印花税与其他财产行为税' => ['经济法基础 · 第6章 财产和行为税法律制度', 2, '印花税纳税人与计税依据；车船税、资源税、城镇土地使用税、耕地占用税等财产行为税概述。'],
        // 经济法基础 · 第7章 税收征管法律制度
        '税收征管概述与税务管理' => ['经济法基础 · 第7章 税收征管法律制度', 3, '税收征管法适用范围与税收征管数字化（2027 大纲新增熟悉考点）；税务登记、账簿凭证管理、纳税申报与数电发票。'],
        '税款征收与税务检查' => ['经济法基础 · 第7章 税收征管法律制度', 3, '税款征收方式与延期缴纳（最长不超过 3 个月）；滞纳金（按日加收 0.05%）；税收保全与强制执行；核定应纳税额情形；税务检查权限。'],
        '税务行政复议与法律责任' => ['经济法基础 · 第7章 税收征管法律制度', 2, '纳税争议复议前置与行政诉讼程序；违反税收法律制度的法律责任。'],
        // 经济法基础 · 第8章 劳动合同与社会保险法律制度
        '劳动合同法律制度' => ['经济法基础 · 第8章 劳动合同与社会保险法律制度', 3, '劳动合同订立与必备条款、试用期（三年以上固定期限和无固定期限不超过 6 个月，试用期工资不低于 80%）、服务期与竞业限制（不超过 2 年）、解除与终止及经济补偿。'],
        '社会保险法律制度' => ['经济法基础 · 第8章 劳动合同与社会保险法律制度', 2, '基本养老保险、基本医疗保险、失业保险、工伤保险、生育保险的覆盖范围与缴纳规定；社会保险费征缴与待遇。'],
    ];

    /** 旧知识点 → 新知识点迁移规则（字符串表示整体迁移；数组按题干关键词优先匹配，最后走 default） */
    private const OLD_KP_MAP = [
        '会计职能与信息质量要求' => '会计基本理论与信息质量要求',
        '会计要素与会计等式' => '会计要素与会计等式',
        '借贷记账法与会计分录' => '借贷记账法与会计科目',
        '会计凭证与账簿' => [
            'rules' => [['contains' => ['账务处理程序'], 'to' => ['账务处理程序与财产清查']]],
            'default' => ['会计凭证与会计账簿'],
        ],
        '会计核算的基本要求' => '会计核算的基本要求',
        '账务处理程序与财产清查' => [
            'rules' => [['contains' => ['信息化', '数据处理'], 'to' => ['会计信息化']]],
            'default' => ['账务处理程序与财产清查'],
        ],
        '货币资金' => '货币资金',
        '交易性金融资产与应收款项' => '交易性金融资产与应收及预付款项',
        '存货与固定资产' => [
            'rules' => [
                ['contains' => ['资产部分'], 'to' => ['存货的确认与计量', '固定资产']],
                ['contains' => ['存货'], 'to' => ['存货的确认与计量']],
            ],
            'default' => ['固定资产'],
        ],
        '存货期末计量方法' => '存货期末计量方法',
        '无形资产' => '无形资产',
        '长期股权投资' => '长期股权投资',
        '长期待摊费用' => '长期待摊费用',
        '短期借款与应付职工薪酬' => [
            'rules' => [['contains' => ['短期借款'], 'to' => ['短期借款与长期借款']]],
            'default' => ['短期薪酬的账务处理'],
        ],
        '应付及预收款项与长期借款' => [
            'rules' => [['contains' => ['长期借款'], 'to' => ['短期借款与长期借款']]],
            'default' => ['应付及预收款项与其他应付款'],
        ],
        '应交税费' => [
            'rules' => [['contains' => ['城市维护建设税'], 'to' => ['城市维护建设税与教育费附加']]],
            'default' => ['应交税费'],
        ],
        '离职后福利' => '离职后福利的账务处理',
        '辞退福利和其他长期职工福利' => '辞退福利和其他长期职工福利',
        '实收资本与留存收益' => [
            'rules' => [
                ['contains' => ['留存收益', '法定公积金'], 'to' => ['留存收益']],
                ['contains' => ['资本公积'], 'to' => ['资本公积与其他综合收益']],
                ['contains' => ['回购'], 'to' => ['实收资本（股本）与其他权益工具']],
                ['contains' => ['属于所有者权益'], 'to' => ['所有者权益概述']],
            ],
            'default' => ['留存收益'],
        ],
        '收入确认与销售商品收入' => '销售商品收入',
        '收入确认五步法与合同成本' => [
            'rules' => [['contains' => ['佣金'], 'to' => ['合同成本']]],
            'default' => ['收入的确认与计量（五步法）'],
        ],
        '期间费用与营业外收支' => [
            'rules' => [['contains' => ['营业外支出'], 'to' => ['营业外收支与利润总额']]],
            'default' => ['期间费用'],
        ],
        '利润与所得税' => '营业外收支与利润总额',
        '所得税费用与递延所得税' => '所得税费用',
        '资产负债表与利润表' => [
            'rules' => [
                ['contains' => ['现金流量表'], 'to' => ['利润表与现金流量表']],
                ['contains' => ['所有者权益变动表'], 'to' => ['所有者权益变动表']],
                ['contains' => ['列报'], 'to' => ['利润表与现金流量表']],
            ],
            'default' => ['资产负债表'],
        ],
        '财务报告附注' => '财务报表附注',
        '产品成本核算' => [
            'rules' => [
                ['contains' => ['辅助生产'], 'to' => ['要素费用与辅助生产费用分配']],
                ['contains' => ['约当产量', '成本计算方法'], 'to' => ['完工产品与在产品成本分配及成本计算方法']],
            ],
            'default' => ['产品成本核算概述'],
        ],
        '政府会计基础' => [
            'rules' => [['contains' => ['预算会计要素', '财务会计'], 'to' => ['政府单位会计核算']]],
            'default' => ['政府会计概述'],
        ],
        '支付结算与票据' => [
            'rules' => [['contains' => ['资金收付'], 'to' => ['支付结算概述与银行结算账户']]],
            'default' => ['票据法律制度'],
        ],
        '增值税与消费税' => '增值税与消费税',
        '企业所得税与个人所得税' => [
            'rules' => [['contains' => ['个人所得税', '综合所得'], 'to' => ['个人所得税法律制度']]],
            'default' => ['企业所得税法律制度'],
        ],
        '劳动合同与社会保险' => [
            'rules' => [['contains' => ['社会保险'], 'to' => ['社会保险法律制度']]],
            'default' => ['劳动合同法律制度'],
        ],
        '会计法律制度' => [
            'rules' => [['contains' => ['不相容职务', '交接'], 'to' => ['会计机构与会计人员']]],
            'default' => ['会计法律制度概述与会计档案管理'],
        ],
        '法律基础与法律责任' => [
            'rules' => [
                ['contains' => ['行政处罚'], 'to' => ['法律责任']],
                ['contains' => ['民事行为能力'], 'to' => ['法律主体']],
            ],
            'default' => ['法律基础'],
        ],
        '财产和行为税法律制度' => [
            'rules' => [
                ['contains' => ['契税', '房产税'], 'to' => ['房产税与契税']],
                ['contains' => ['土地增值税'], 'to' => ['土地增值税']],
            ],
            'default' => ['印花税与其他财产行为税'],
        ],
        '税收征管制度与数字化' => [
            'rules' => [
                ['contains' => ['数字化', '数电发票'], 'to' => ['税收征管概述与税务管理']],
                ['contains' => ['救济', '行政复议'], 'to' => ['税务行政复议与法律责任']],
            ],
            'default' => ['税款征收与税务检查'],
        ],
    ];

    /** 题干关键词附加关联（跨小节交叉考点，同章内） */
    private const EXTRA_KEYWORD_LINKS = [
        '原始凭证' => ['会计凭证与会计账簿'],
    ];

    /** 2027 新结构下新增的 4 道 2027 真题风格题目（补充新教材小节考点） */
    private const NEW_QUESTIONS = [
        [
            '初级会计实务 · 第1章 总论',
            ['会计人员职业道德规范与会计准则体系'],
            'single',
            2,
            '根据《会计人员职业道德规范》，会计人员应当坚持准则、不做假账。下列各项中，最能体现「坚持准则」要求的是（　　）。',
            [
                '按照单位负责人授意调整收入确认时点以完成考核指标',
                '拒绝办理单位负责人授意的违反国家统一会计制度的收支事项，并按规定报告',
                '为维护客户关系，对原始凭证中的金额错误直接代为更正后入账',
                '为提高工作效率，省略对原始凭证真实性、合法性的审核',
            ],
            ['B'],
            '「坚持准则」要求会计人员熟悉国家法律法规和国家统一的会计制度，始终坚持按法律法规和国家统一的会计制度的要求进行会计核算、实施会计监督；对不真实、不合法的原始凭证有权不予接受并向单位负责人报告。A、C、D 均违反诚实守信、客观公正与依法核算要求。',
        ],
        [
            '初级会计实务 · 第1章 总论',
            ['会计人员职业道德规范与会计准则体系'],
            'judge',
            2,
            '判断：我国政府会计准则制度体系仅包括政府会计基本准则和具体准则，不包括政府会计制度。',
            null,
            ['B'],
            '我国政府会计准则制度体系由政府会计基本准则、具体准则及应用指南、政府会计制度等构成，并非仅包括基本准则和具体准则，题干表述错误。',
        ],
        [
            '初级会计实务 · 第7章 费用',
            ['费用概述与营业成本'],
            'single',
            2,
            '下列各项中，应计入企业营业成本的是（　　）。',
            [
                '销售商品结转的库存商品成本',
                '行政管理部门发生的办公费',
                '支付的税收滞纳金',
                '发生的广告宣传费',
            ],
            ['A'],
            '营业成本包括主营业务成本和其他业务成本，销售商品结转的库存商品成本计入主营业务成本；B、D 分别计入管理费用、销售费用（期间费用），C 计入营业外支出。',
        ],
        [
            '初级会计实务 · 第7章 费用',
            ['费用概述与营业成本'],
            'single',
            2,
            '下列各项税费中，应通过「税金及附加」科目核算的是（　　）。',
            [
                '企业缴纳的增值税',
                '企业缴纳的企业所得税',
                '企业按规定计算缴纳的房产税',
                '企业为员工代扣代缴的个人所得税',
            ],
            ['C'],
            '房产税、城镇土地使用税、车船税、印花税等计入税金及附加；增值税属于价外税，不通过税金及附加核算；企业所得税计入所得税费用；代扣代缴个人所得税通过「应交税费——应交个人所得税」核算。',
        ],
    ];

    public function run(): void
    {
        $exam = Exam::where('name', '初级会计专业技术资格')->first();
        if (! $exam) {
            throw new \RuntimeException('JuniorAccounting2027Seeder: 初级会计考试不存在，请先运行 CatalogExamSeeder');
        }

        $data = require __DIR__.'/data/junior_accounting_2027.php';
        $base = require __DIR__.'/data/exams/05_accounting.php';

        DB::transaction(function () use ($exam, $data, $base) {
            // 1) 旧 6 章结构（首次 seed 后）先补齐历史 2027 新增知识点与题目
            if ($this->legacyStructureExists($exam)) {
                $this->upsertLegacyChaptersAndKps($exam, $data);
                $this->seedQuestionRows($exam, $data['questions'], $exam->chapters()->with('kps')->get()->keyBy('name'));
            }

            // 2) 重写为 2027 年实际 19 章结构（11 实务 + 8 经济法），并迁移全部题目与知识点
            $this->ensureNewChaptersAndKps($exam);
            $this->migrateQuestions($exam);

            // 3) 新结构新增考点题目
            $chapters = $exam->chapters()->with('kps')->get()->keyBy('name');
            $inserted = $this->seedQuestionRows($exam, self::NEW_QUESTIONS, $chapters);

            // 4) 年份大纲版本、考试说明与展示卷同步
            $this->upsertExamMetaAndEditions($exam, $data);
            $this->syncShowcasePapers($exam, app(PaperService::class), $base['hot_papers']);
            $this->assertStructureCoverage($exam);

            if ($this->command) {
                $this->command->info('初级会计 2027 大纲升级完成：实际 19 章 / '.count(self::KP_SPECS).' 个知识点 / 题库共 '.Question::where('exam_id', $exam->id)->count()." 题（本次新增 {$inserted} 题）。");
            }
        });

        app(OwnerContext::class)->reset();
    }

    private function legacyStructureExists(Exam $exam): bool
    {
        return $exam->chapters()->where('name', '第6章 经济法基础')->exists();
    }

    /** 旧 6 章结构阶段：仅补齐 2027 新增的 14 个知识点与历史 2027 题目 */
    private function upsertLegacyChaptersAndKps(Exam $exam, array $data): void
    {
        $existingChapters = $exam->chapters()->get()->keyBy('name');

        foreach (self::LEGACY_CHAPTER_ORDER as $ci => $name) {
            $chapter = $existingChapters->get($name);
            if (! $chapter) {
                $chapter = Chapter::create([
                    'exam_id' => $exam->id,
                    'name' => $name,
                    'description' => '历史整合章节（即将迁移到 2027 实际章节）',
                    'position' => $ci,
                ]);
            }

            $kpPos = $chapter->kps()->max('position') ?? -1;
            foreach ($data['new_kps'][$name] ?? [] as $kpRow) {
                [$kpName, $summary, $importance] = $kpRow;
                $kp = $chapter->kps()->where('name', $kpName)->first();
                if ($kp) {
                    $kp->update(['summary' => $summary, 'importance' => $importance]);
                } else {
                    $chapter->kps()->create([
                        'exam_id' => $exam->id,
                        'name' => $kpName,
                        'summary' => $summary,
                        'importance' => $importance,
                        'position' => ++$kpPos,
                    ]);
                }
            }
        }
    }

    private function ensureNewChaptersAndKps(Exam $exam): void
    {
        $existingChapters = $exam->chapters()->get()->keyBy('name');

        $ci = 0;
        foreach (self::CHAPTERS as $name => $desc) {
            $chapter = $existingChapters->get($name);
            if ($chapter) {
                $chapter->update(['description' => $desc, 'position' => $ci]);
            } else {
                $chapter = Chapter::create([
                    'exam_id' => $exam->id,
                    'name' => $name,
                    'description' => $desc,
                    'position' => $ci,
                ]);
            }
            $ci++;
        }

        $chapters = $exam->chapters()->get()->keyBy('name');
        $existingKps = KnowledgePoint::where('exam_id', $exam->id)->get()->keyBy('name');
        $positions = [];

        foreach (self::KP_SPECS as $kpName => [$chapterName, $importance, $summary]) {
            $chapter = $chapters->get($chapterName);
            if (! $chapter) {
                throw new \RuntimeException("JuniorAccounting2027Seeder: 新章节不存在 [{$chapterName}]");
            }
            $pos = $positions[$chapterName] ?? 0;
            $positions[$chapterName] = $pos + 1;

            $kp = $existingKps->get($kpName);
            if ($kp) {
                $kp->update([
                    'chapter_id' => $chapter->id,
                    'exam_id' => $exam->id,
                    'summary' => $summary,
                    'importance' => $importance,
                    'position' => $pos,
                ]);
            } else {
                KnowledgePoint::create([
                    'exam_id' => $exam->id,
                    'chapter_id' => $chapter->id,
                    'name' => $kpName,
                    'summary' => $summary,
                    'importance' => $importance,
                    'position' => $pos,
                ]);
            }
        }
    }

    private function migrateQuestions(Exam $exam): void
    {
        $newKpNames = array_keys(self::KP_SPECS);
        $kps = KnowledgePoint::where('exam_id', $exam->id)->whereIn('name', $newKpNames)->get()->keyBy('name');

        $questions = Question::where('exam_id', $exam->id)->with('knowledgePoints')->get();
        foreach ($questions as $q) {
            $oldNames = $q->knowledgePoints->pluck('name')->all();
            $targets = [];

            foreach ($oldNames as $oldName) {
                if (isset(self::OLD_KP_MAP[$oldName])) {
                    foreach ($this->mapLegacyKp(self::OLD_KP_MAP[$oldName], $q->stem) as $target) {
                        $targets[] = $target;
                    }

                    continue;
                }
                if (isset(self::KP_SPECS[$oldName])) {
                    $targets[] = $oldName;

                    continue;
                }
                throw new \RuntimeException("JuniorAccounting2027Seeder: 旧知识点未配置迁移规则 [{$oldName}]（题目：{$q->stem}）");
            }

            foreach (self::EXTRA_KEYWORD_LINKS as $keyword => $extra) {
                if (str_contains($q->stem, $keyword)) {
                    foreach ($extra as $name) {
                        $targets[] = $name;
                    }
                }
            }

            $targets = array_values(array_unique($targets));
            if ($targets === []) {
                throw new \RuntimeException("JuniorAccounting2027Seeder: 题目未能映射到新知识点（{$q->stem}）");
            }

            $ids = [];
            foreach ($targets as $name) {
                if (! isset($kps[$name])) {
                    throw new \RuntimeException("JuniorAccounting2027Seeder: 迁移目标知识点不存在 [{$name}]（题目：{$q->stem}）");
                }
                $ids[] = $kps[$name]->id;
            }

            $q->knowledgePoints()->sync($ids);
            $q->chapter_id = $kps[$targets[0]]->chapter_id;
            $q->save();
        }

        // 清理旧知识点与旧章节（题目与知识点关联已迁移）
        $legacyKps = KnowledgePoint::where('exam_id', $exam->id)->whereNotIn('name', $newKpNames)->get();
        foreach ($legacyKps as $kp) {
            $kp->questions()->detach();
            $kp->delete();
        }
        Chapter::where('exam_id', $exam->id)->whereNotIn('name', array_keys(self::CHAPTERS))->delete();
    }

    private function mapLegacyKp(string|array $rule, string $stem): array
    {
        if (is_string($rule)) {
            return [$rule];
        }
        foreach ($rule['rules'] ?? [] as $condition) {
            foreach ($condition['contains'] as $keyword) {
                if (str_contains($stem, $keyword)) {
                    return $condition['to'];
                }
            }
        }

        return $rule['default'] ?? [];
    }

    private function seedQuestionRows(Exam $exam, array $rows, $chapters): int
    {
        $existingStems = Question::where('exam_id', $exam->id)->pluck('stem')->flip()->all();
        $inserted = 0;

        foreach ($rows as $i => $row) {
            [$chapterName, $kpNames, $type, $difficulty, $stem, $options, $answer, $explanation] = $row;
            if (isset($existingStems[$stem])) {
                continue;
            }

            $chapter = $chapters->get($chapterName);
            if (! $chapter) {
                throw new \RuntimeException("JuniorAccounting2027Seeder: 章节不存在 [{$chapterName}]（第 ".($i + 1).' 题）');
            }

            $kpIds = [];
            foreach ($kpNames as $kpName) {
                $kp = $chapter->kps->firstWhere('name', $kpName);
                if (! $kp) {
                    throw new \RuntimeException("JuniorAccounting2027Seeder: 知识点不存在 [{$chapterName} / {$kpName}]（第 ".($i + 1).' 题）');
                }
                $kpIds[] = $kp->id;
            }

            if ($type === 'judge') {
                $opts = [['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']];
            } else {
                if (! is_array($options) || count($options) < 3) {
                    throw new \RuntimeException('JuniorAccounting2027Seeder: 选项不足（第 '.($i + 1)." 题 {$stem}）");
                }
                $opts = [];
                foreach (array_values($options) as $j => $text) {
                    $opts[] = ['key' => chr(65 + $j), 'text' => $text];
                }
            }

            $keys = array_column($opts, 'key');
            $answer = array_values($answer);
            sort($answer);
            if ($answer === [] || array_diff($answer, $keys)) {
                throw new \RuntimeException('JuniorAccounting2027Seeder: 答案不在选项内（第 '.($i + 1)." 题 {$stem}）");
            }
            if ($type === 'single' && count($answer) !== 1) {
                throw new \RuntimeException('JuniorAccounting2027Seeder: 单选题答案不唯一（第 '.($i + 1)." 题 {$stem}）");
            }
            if ($type === 'multiple' && count($answer) < 2) {
                throw new \RuntimeException('JuniorAccounting2027Seeder: 多选题答案少于 2 个（第 '.($i + 1)." 题 {$stem}）");
            }

            $q = Question::create([
                'exam_id' => $exam->id,
                'chapter_id' => $chapter->id,
                'type' => $type,
                'difficulty' => $difficulty,
                'stem' => $stem,
                'options' => $opts,
                'answer' => $answer,
                'explanation' => $explanation,
                'source' => 'builtin',
                'year' => 2027,
            ]);
            $q->knowledgePoints()->sync($kpIds);
            $existingStems[$stem] = true;
            $inserted++;
        }

        return $inserted;
    }

    private function upsertExamMetaAndEditions(Exam $exam, array $data): void
    {
        $spec = $data['edition_2027'];

        $chapterNotes2027 = [];
        foreach (self::CHAPTERS as $name => $desc) {
            $chapterNotes2027[$name] = $desc;
        }

        $kpNotes2027 = [];
        foreach (self::KP_SPECS as $name => [$chapter, $importance, $summary]) {
            $kpNotes2027[$name] = "【2027 版教材讲义】{$summary}";
        }

        $editions = collect($exam->syllabus_editions ?? [])->keyBy('year');

        $structureNote = '【章节结构】按 2027 年官方大纲与教材实际章节重写为 19 章：《初级会计实务》11 章（总论、会计基础、资产、负债、所有者权益、收入、费用、利润、财务报告、产品成本核算、政府会计基础）与《经济法基础》8 章（总论、会计法律制度、支付结算法律制度、税法概述及货物和劳务税法律制度、所得税法律制度、财产和行为税法律制度、税收征管法律制度、劳动合同与社会保险法律制度）。';

        $edition2027 = [
            'year' => 2027,
            'label' => $spec['label'],
            'note' => '2027 年度初级会计专业技术资格考试大纲与教材配套版本（最新推荐），按《初级会计实务》11 章与《经济法基础》8 章实际教材章节组织。'.($spec['note'] ?? ''),
            'changes' => array_merge([$structureNote], $spec['changes']),
            'chapter_notes' => $chapterNotes2027,
            'kp_notes' => $kpNotes2027,
        ];

        // 2026 与 2025 版次保留，但章节说明与知识点讲义统一改为新章节 / 新知识点键
        foreach ([2026, 2025] as $pastYear) {
            $past = $editions->get($pastYear) ?? [
                'year' => $pastYear,
                'label' => "{$pastYear} 年度初级会计专业技术资格考试大纲与教材",
                'note' => '',
                'changes' => [],
            ];
            $pastChapterNotes = [];
            foreach (self::CHAPTERS as $name => $desc) {
                $pastChapterNotes[$name] = "【{$pastYear} 版教材】按 {$pastYear} 年度官方教材口径整理（原按 6 大模块整合），2027 版已按实际教材章节拆分，核心内容一致，调整见 2027 版说明。";
            }
            $pastKpNotes = [];
            foreach (self::KP_SPECS as $name => [$chapter, $importance, $summary]) {
                $pastKpNotes[$name] = "【{$pastYear} 版教材讲义】{$summary}（{$pastYear} 版教材口径；2027 年大纲新增或调整的考点以 2027 版为准）";
            }
            $past['chapter_notes'] = $pastChapterNotes;
            $past['kp_notes'] = $pastKpNotes;
            $editions->put($pastYear, $past);
        }

        $editions->put(2027, $edition2027);
        $sortedEditions = $editions->values()->sortByDesc('year')->values()->all();

        $exam->update([
            'description' => '初级会计专业技术资格考试（已按财政部 2026 年 12 月发布的 2027 年正式大纲与教材实际章节更新）：《初级会计实务》11 章与《经济法基础》8 章共 19 章配套教材讲义、2027 年最新题库与标准模拟卷。新增「会计核算的基本要求」「税收征管数字化」考点，删除投资性房地产、应付债券及指定旧考点，存货期末计量与职工薪酬按新口径编写；支持 2027/2026/2025 年份大纲与题目切换。',
            'syllabus_editions' => $sortedEditions,
        ]);
    }

    private function assertStructureCoverage(Exam $exam): void
    {
        $chapters = $exam->chapters()->with('kps')->orderBy('position')->get();
        if ($chapters->count() !== count(self::CHAPTERS)) {
            throw new \RuntimeException('JuniorAccounting2027Seeder: 章节数量应为 '.count(self::CHAPTERS).'，实际 '.$chapters->count());
        }
        $kps = KnowledgePoint::where('exam_id', $exam->id)->get();
        if ($kps->count() !== count(self::KP_SPECS)) {
            throw new \RuntimeException('JuniorAccounting2027Seeder: 知识点数量应为 '.count(self::KP_SPECS).'，实际 '.$kps->count());
        }
        $perKp = DB::table('question_knowledge_point')
            ->join('questions', 'questions.id', '=', 'question_knowledge_point.question_id')
            ->where('questions.exam_id', $exam->id)
            ->selectRaw('question_knowledge_point.knowledge_point_id, count(*) as c')
            ->groupBy('question_knowledge_point.knowledge_point_id')
            ->pluck('c', 'knowledge_point_id');
        foreach ($kps as $kp) {
            if ((int) ($perKp[$kp->id] ?? 0) < 1) {
                throw new \RuntimeException("JuniorAccounting2027Seeder: 知识点「{$kp->name}」没有配套题目");
            }
        }
        foreach ($chapters as $chapter) {
            if ($chapter->kps->isEmpty()) {
                throw new \RuntimeException("JuniorAccounting2027Seeder: 章节「{$chapter->name}」没有知识点");
            }
        }
    }

    private function syncShowcasePapers(Exam $exam, PaperService $papers, array $hotSpecs): void
    {
        app(OwnerContext::class)->reset();
        $papersService = app(PaperService::class);
        $keptIds = [];

        foreach ($hotSpecs as $spec) {
            $kind = $spec['kind'];
            $year = (int) $spec['year'];
            $counts = $papersService->defaultCounts($kind);
            $picked = $papersService->pickFromBank($exam, $counts, ['difficulty' => 'balanced', 'year' => $year]);
            if ($picked->isEmpty()) {
                continue;
            }
            $ordered = $papersService->orderQuestions($exam, $picked, $counts);
            $meta = [
                'source' => 'bank',
                'requested_counts' => $counts,
                'showcase' => true,
                'year' => $year,
            ];
            if ($year === 2027) {
                $meta['syllabus'] = '2027-official';
            }

            $total = 0.0;
            foreach ($ordered as $q) {
                $total += (float) (PaperService::SCORE_RULE[$q->type] ?? 2);
            }
            $total = round($total, 1);

            // 优先原位更新同 kind + year 的公开展示卷，保持试卷 ID 与历史链接稳定
            $paper = Paper::where('exam_id', $exam->id)
                ->whereNull('user_id')
                ->whereNull('guest_id')
                ->where('kind', $kind)
                ->where('year', $year)
                ->get()
                ->first(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false));

            if ($paper) {
                $paper->update([
                    'title' => $spec['title'],
                    'question_ids' => $ordered->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'duration_min' => $spec['minutes'] ?? $papersService->defaultDuration($kind),
                    'total_score' => $total,
                    'pass_score' => round($total * (float) $exam->pass_ratio, 1),
                    'score_rule' => PaperService::SCORE_RULE,
                    'status' => 'ready',
                    'meta' => $meta,
                    'user_id' => null,
                    'guest_id' => null,
                ]);
            } else {
                $paper = $papersService->createPaper($exam, $kind, $ordered, $spec['title'], $spec['minutes'] ?? null, $meta);
            }

            $keptIds[] = $paper->id;
        }

        // 清理多余的旧公开展示卷（仅删除无作答记录的展示卷，保护真实作答历史）
        Paper::where('exam_id', $exam->id)
            ->whereNull('user_id')
            ->whereNull('guest_id')
            ->get()
            ->filter(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false) && ! in_array($p->id, $keptIds, true))
            ->each(function (Paper $p) {
                if ($p->attempts()->count() === 0) {
                    $p->delete();
                }
            });
    }
}
