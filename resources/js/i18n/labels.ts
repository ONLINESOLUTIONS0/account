export type AppLocale = 'en' | 'hi' | 'hinglish';

export interface UiDictionary {
    simpleMode: string;
    proMode: string;
    switchToPro: string;
    switchToSimple: string;
    posCounter: string;
    greeting: string;
    subtitle: string;
    createBill: string;
    createBillDesc: string;
    moneyIn: string;
    moneyInDesc: string;
    moneyOut: string;
    moneyOutDesc: string;
    stockCheck: string;
    stockCheckDesc: string;
    toReceive: string;
    toPay: string;
    cashAndBank: string;
    monthSales: string;
    recentActivity: string;
    shareWhatsApp: string;
    reverseBill: string;
    noJargonTip: string;
    recentEntriesTitle: string;
    copilotTitle: string;
    copilotPlaceholder: string;
    copilotAsk: string;
    copilotPresets: string[];
    scanBillTitle: string;
    scanBillBtn: string;
    save: string;
    backHome: string;
    logout: string;
}

const DICTS: Record<AppLocale, UiDictionary> = {
    en: {
        simpleMode: 'Simple Mode',
        proMode: 'Pro / CA Mode',
        switchToPro: 'Switch to Pro / CA',
        switchToSimple: 'Switch to Simple Mode',
        posCounter: 'POS Counter',
        greeting: 'Manage your business in plain words',
        subtitle: 'GST, stock & double-entry accounting happen automatically behind every click.',
        createBill: 'Create Bill',
        createBillDesc: 'Make a GST bill & share on WhatsApp',
        moneyIn: 'Money In',
        moneyInDesc: 'Record customer payment received',
        moneyOut: 'Money Out / Expense',
        moneyOutDesc: 'Pay a supplier or log rent/expenses',
        stockCheck: 'Check Stock',
        stockCheckDesc: 'See items in stock & add new items',
        toReceive: 'To Receive (Customers)',
        toPay: 'To Pay (Suppliers)',
        cashAndBank: 'Cash & Bank Balance',
        monthSales: 'This Month Sales',
        recentActivity: 'Recent Bills & Payments',
        shareWhatsApp: 'WhatsApp',
        reverseBill: 'Cancel / Reverse',
        noJargonTip: 'No Dr/Cr accounting knowledge needed here — LedgerCraft balances your books automatically.',
        recentEntriesTitle: 'Recent Entries & Safe Reverse',
        copilotTitle: 'Ask Business Assistant (EN / HI / Hinglish)',
        copilotPlaceholder: 'e.g. Aaj kitna paisa lena hai? / Net profit / Stock value',
        copilotAsk: 'Ask',
        copilotPresets: ['Net profit?', 'To receive from customers?', 'Total payable?', 'Stock value?'],
        scanBillTitle: 'Smart Bill Text / OCR Scan',
        scanBillBtn: 'Scan & Draft Bill',
        save: 'Save',
        backHome: 'Back to Home',
        logout: 'Sign Out',
    },
    hi: {
        simpleMode: 'आसान मोड',
        proMode: 'Pro / CA मोड',
        switchToPro: 'Pro / CA मोड खोलें',
        switchToSimple: 'आसान मोड में आएं',
        posCounter: 'POS काउंटर',
        greeting: 'आसान भाषा में अपना व्यापार संभालें',
        subtitle: 'हर बिल और पेमेंट के पीछे GST, स्टॉक और डबल-एंट्री अपने-आप सही दर्ज होती है।',
        createBill: 'बिल बनाएं',
        createBillDesc: 'ग्राहक के लिए बिल बनाएं और WhatsApp पर भेजें',
        moneyIn: 'पैसे आए',
        moneyInDesc: 'ग्राहक से मिला पैसा तुरंत दर्ज करें',
        moneyOut: 'खर्च / पेमेंट',
        moneyOutDesc: 'सप्लायर को पैसे दें या दुकान का खर्च लिखें',
        stockCheck: 'स्टॉक देखें',
        stockCheckDesc: 'सामान कितना बचा है देखें और नया माल जोड़ें',
        toReceive: 'ग्राहकों से लेना है',
        toPay: 'सप्लायर को देना है',
        cashAndBank: 'नकद और बैंक बैलेंस',
        monthSales: 'इस महीने की बिक्री',
        recentActivity: 'हाल के बिल और लेन-देन',
        shareWhatsApp: 'WhatsApp भेजें',
        reverseBill: 'रद्द / रिवर्स करें',
        noJargonTip: 'यहाँ Debit/Credit की चिंता नहीं—आप सिर्फ सरल जानकारी भरें, बाकी खाते खुद संभलेंगे।',
        recentEntriesTitle: 'हाल की प्रविष्टियाँ और सुरक्षित रिवर्स',
        copilotTitle: 'बिज़नेस सहायक से पूछें (हिन्दी / Hinglish / EN)',
        copilotPlaceholder: 'जैसे: ग्राहकों से कितना पैसा लेना है? / स्टॉक की कीमत?',
        copilotAsk: 'पूछें',
        copilotPresets: ['कितना पैसा लेना है?', 'मुनाफा कितना हुआ?', 'स्टॉक कितना है?', 'नकद और बैंक?'],
        scanBillTitle: 'स्मार्ट बिल टेक्स्ट स्कैन (OCR)',
        scanBillBtn: 'स्कैन करके ड्राफ्ट बनाएं',
        save: 'सेव करें',
        backHome: 'होम पर वापस',
        logout: 'लॉग आउट',
    },
    hinglish: {
        simpleMode: 'Simple Mode',
        proMode: 'Pro / CA Mode',
        switchToPro: 'Pro / CA Mode Kholen',
        switchToSimple: 'Simple Mode Me Aayein',
        posCounter: 'POS Counter',
        greeting: 'Apna business aaram se manage karein',
        subtitle: 'Har bill aur entry ke piche GST, stock aur pakki accounting auto-save hoti hai.',
        createBill: 'Bill Banao',
        createBillDesc: 'Customer ka bill banao aur WhatsApp bhejo',
        moneyIn: 'Paise Aaye',
        moneyInDesc: 'Customer se mila payment record karein',
        moneyOut: 'Kharch / Payment',
        moneyOutDesc: 'Supplier payment ya dukaan ka kharch likhein',
        stockCheck: 'Stock Dekho',
        stockCheckDesc: 'Bacha hua maal dekhein aur naya item jodein',
        toReceive: 'Lena Hai (Customers)',
        toPay: 'Dena Hai (Suppliers)',
        cashAndBank: 'Cash aur Bank',
        monthSales: 'Is Mahine ki Bikri',
        recentActivity: 'Taaza Bills aur Entries',
        shareWhatsApp: 'WhatsApp Bhejo',
        reverseBill: 'Cancel / Reverse',
        noJargonTip: 'Dr/Cr ka tension nahi — bas customer, item aur amount daalein, accounting automatic hogi.',
        recentEntriesTitle: 'Taaza Entries aur Safe Reverse',
        copilotTitle: 'Business Assistant Se Poochein (Hinglish / HI / EN)',
        copilotPlaceholder: 'Jaise: Kitna paisa lena hai? / Munafa / Stock kitna hai?',
        copilotAsk: 'Poochein',
        copilotPresets: ['Kitna paisa lena hai?', 'Munafa kitna hua?', 'Stock kitna hai?', 'Cash aur bank?'],
        scanBillTitle: 'Smart Bill Text / OCR Scan',
        scanBillBtn: 'Scan Karke Bill Banao',
        save: 'Save Karein',
        backHome: 'Home Par Jaayein',
        logout: 'Logout',
    },
};

export const getLabels = (locale?: string): UiDictionary => {
    if (locale === 'hi' || locale === 'hinglish' || locale === 'en') {
        return DICTS[locale];
    }
    return DICTS.en;
};
