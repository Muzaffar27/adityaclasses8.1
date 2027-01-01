<?php

namespace App\Services;

/** Recognise complete, reviewed conceptual answers; other wording requires tutor judgment. */
class ReviewedShortAnswerRules
{
    private const ANSWERS = [
        'What is a non-current asset?' => [
            'An asset held for long-term use rather than expected to be realised within the normal operating cycle or 12 months.',
            'An asset held for use in the business for more than one year.', 'A long-term asset used in the business for more than 12 months.', 'An asset expected to be used for more than one accounting year.',
        ],
        'What is the difference between "purchases" and "purchase" (or buying a non-current asset)?' => [
            'Purchases means goods bought for resale; a non-current asset purchase is recorded in the appropriate asset account.',
            'Purchases are goods bought for resale, whereas a non-current asset is bought for use in the business.', 'Goods bought for resale go to Purchases; assets bought for long-term use go to the relevant asset account.',
        ],
        'Give two examples of drawings made by a sole trader.' => [
            'Cash withdrawn for personal use and inventory taken home for personal use.', 'Cash and goods withdrawn for private use.', 'Cash taken for personal use and stock taken for personal use.', 'Paying personal expenses from the business bank account and taking goods for personal use.', 'Taking money and goods from the business for personal use.',
        ],
        'State the main difference between a current liability and a non-current liability.' => [
            'Current liabilities are normally settled within the operating cycle or due within 12 months; non-current liabilities are other liabilities.',
            'A current liability is due within one year and a non-current liability is due after one year.', 'Current liabilities are payable within 12 months; non-current liabilities are payable after 12 months.', 'Current liabilities are short-term obligations and non-current liabilities are long-term obligations.',
        ],
        'Is the purchase of a motor vehicle for business delivery recorded in the Purchases account? Explain briefly.' => [
            'No. Debit the motor vehicles asset account.', 'No, it is recorded in the motor vehicles account because it is a non-current asset.', 'No, because the vehicle is for use in the business and not for resale.', 'No. Purchases is for goods bought for resale, and the vehicle is a non-current asset.',
        ],
        'What is a bank overdraft, and under which category of liabilities does it fall?' => [
            'A bank overdraft is borrowing through a bank account beyond its available balance, normally a current liability.',
            'A bank overdraft occurs when more money is withdrawn than is available in the bank account; it is a current liability.', 'A negative bank balance is a current liability.', 'Money owed to the bank from withdrawing more than the balance; current liability.',
        ],
        'List three examples of non-current liabilities.' => [
            'A long-term loan, bonds payable due after 12 months, and deferred tax liabilities.', 'Long-term bank loan, mortgage payable after one year and debentures payable after one year.', 'Long-term loan, long-term lease liability and deferred tax liability.',
        ],
        'What are "sales" in accounting?' => [
            'Revenue earned from selling goods or services.', 'Income earned from selling goods or services.', 'Revenue from sales of goods and services.', 'Money earned from selling goods or services.', 'Goods sold to customers.',
        ],
        'What is an intangible asset? Give one example.' => [
            'An identifiable non-physical asset, such as a patent.', 'An asset without physical substance, for example a patent.', 'An asset that has no physical form, such as a trademark.', 'A non-physical asset such as a registered trademark.', 'An asset with no physical substance, for example a copyright.', 'An identifiable non-physical asset such as a licence.',
        ],
        "How do purchases and sales affect a business's inventory (stock) levels?" => [
            'Purchases increase inventory quantities; sales decrease them.', 'Purchases increase stock and sales decrease stock.', 'Purchases increase the inventory level while sales reduce it.', 'Buying goods increases stock; selling goods reduces stock.',
        ],
        'What are "purchases" in accounting?' => [
            'Goods bought by the business for resale.', 'Goods bought for resale.', 'Goods purchased for resale.', 'Goods acquired by a business to sell to customers.', 'Purchases are goods bought to be resold.',
        ],
        'Define a current asset.' => [
            'An asset expected to be realised, sold or consumed in the normal operating cycle or within twelve months, including unrestricted cash.',
            'An asset expected to be converted into cash or used within one year.', 'An asset that is expected to be realised within 12 months or the normal operating cycle.', 'An asset expected to be sold, used or converted into cash within 12 months.',
        ],
        'Define the term liability in accounting.' => [
            'A present obligation arising from past events to transfer an economic resource.', 'An amount that the business owes to another person or organisation.', 'A debt or obligation owed by the business.', 'An obligation of the business to pay or transfer resources.', 'An amount owed by the business to outsiders.',
        ],
        'What is capital in accounting?' => [
            "The owner's investment or ownership interest in the business.", 'Money or other assets invested by the owner in the business.', 'The amount invested by the owner in the business.', 'The investment of the owner in the business.', 'The ownership interest in the business.',
        ],
        'What is a tangible asset? Give one example.' => [
            'A physical asset, such as a building.', 'An asset with physical substance, for example a motor vehicle.', 'An asset that can be physically touched, such as equipment.', 'A physical asset such as machinery.', 'An asset with a physical form, for example a building.', 'An asset that can be seen and touched, such as furniture.',
        ],
        'How can a business owner invest capital into a business other than cash?' => [
            'Contribute non-cash assets, such as equipment, inventory or a vehicle.', 'By contributing an asset to the business, such as a motor vehicle.', 'By introducing goods or equipment into the business.', 'By transferring their own equipment into the business.', 'By investing non-cash assets in the business.',
        ],
        'State one difference between capital and drawings.' => [
            "Capital increases the owner's investment; drawings reduce it.", 'Capital is money or assets introduced into the business while drawings are money or assets withdrawn for personal use.', 'Capital increases equity and drawings decrease equity.', 'Capital is invested by the owner and drawings are withdrawn by the owner for personal use.',
        ],
        'What is drawings in accounting?' => [
            'Cash, goods or other assets withdrawn by the owner for personal use.', 'Money or goods taken out of the business by the owner for personal use.', 'Assets withdrawn by the owner for private use.', 'Money withdrawn from the business for personal use.', 'Cash or goods taken by the owner for personal use.',
        ],
        'List two examples of current liabilities.' => [
            'Trade payables and a short-term loan.', 'Trade payables and bank overdraft.', 'Accounts payable and bank overdraft.', 'Creditors and an overdraft.', 'Short-term loan and bank overdraft.', 'Trade payables and accrued expenses.', 'Accrued expenses and tax payable.',
        ],
        'Define an asset in accounting.' => [
            'A resource controlled by the business from past events that is expected to provide future economic benefits.', 'A resource controlled by a business that is expected to provide future economic benefits.', 'Something owned or controlled by the business that has economic value.', 'A resource controlled by the business that can generate future benefits.',
        ],
        '(c) Suggest how the student could improve the reliability of her results. [2]' => [
            'Repeat the measurements under the same conditions and calculate the mean.', 'Repeat the experiment and calculate the mean.', 'Repeat the measurements several times and calculate an average.', 'Take several readings and work out the average.', 'Repeat the experiment under the same conditions and calculate the average pulse rate.',
        ],
        'Suggest one dietary change that Person B could make to reduce the risk of hypertension.' => [
            'Reduce salt consumption.', 'Eat less salt.', 'Reduce sodium intake.', 'Reduce salt intake.', 'Consume less salty food.', 'Avoid adding excess salt to food.', 'Eat fewer high-sodium foods.', 'Reduce the amount of salt in the diet.',
        ],
    ];

    public function suggest(array $content): ?array
    {
        if (!empty($content['math'])||!empty($content['diagrams'])) return null;
        $text=$content['text']??'';$instruction=$content['instructions']??'';
        if(!isset(self::ANSWERS[$text]))return null;
        $required=match($text){
            '(c) Suggest how the student could improve the reliability of her results. [2]'=>'A student wants to investigate how the duration of exercise affects pulse rate.',
            'Suggest one dietary change that Person B could make to reduce the risk of hypertension.'=>"The table shows the lifestyle habits of two individuals.\nLifestyle habit | Person A | Person B\nPhysical exercise | Regular | Rarely\nSalt consumption | Low | High\nSmoking | No | Yes\nConsumption of fatty foods | Low | High",
            default=>'',
        };
        if($instruction!==$required)return null;
        $answers=self::ANSWERS[$text];
        return ['supported'=>true,'generator'=>'verified-short-answer-v1','answer'=>['final_answer'=>$answers[0],'accepted_answers'=>array_slice($answers,1),'working'=>['A complete answer must state the requested concept or examples. Equivalent wording outside the verified phrases requires tutor review.'],'marks'=>null,'marking_method'=>'exact_symbolic','answer_form'=>'reviewed_short_answer','unit'=>null,'rubric'=>[]]];
    }

    public function compare(string $response,string $expected): ?bool
    {
        $target=$this->normal($expected);$actual=$this->normal($response);
        if($actual===''||$target==='')return null;
        foreach(self::ANSWERS as $answers){
            $variants=array_map($this->normal(...),$answers);
            if(in_array($target,$variants,true)) return in_array($actual,$variants,true)?true:null;
        }
        return null;
    }

    private function normal(string $text): string
    {
        $text=preg_replace('/\\\\(?:text|mathrm)\{([^{}]+)\}/u','$1',$text);
        $text=strtr($text,['’'=>"'",'–'=>'-','—'=>'-','\\quad'=>' ','\\qquad'=>' ']);
        $text=strtolower(trim(preg_replace('/[.,;:!?]+/u',' ',$text)));
        return trim(preg_replace('/\s+/u',' ',$text));
    }
}
