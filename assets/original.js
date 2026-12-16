
        // SHADE was founded on 10 September 2013 in Kerala.
        function shadeServiceYears(now = new Date()) {
            const parts = new Intl.DateTimeFormat('en-IN', {
                timeZone: 'Asia/Kolkata', year: 'numeric', month: 'numeric', day: 'numeric'
            }).formatToParts(now);
            const get = type => Number(parts.find(part => part.type === type).value);
            const beforeAnniversary = get('month') * 100 + get('day') < 910;
            return Math.max(0, get('year') - 2013 - Number(beforeAnniversary));
        }

        function shadeApp() {
            return {
                lang: 'en',
                serviceYears: shadeServiceYears(),
                init() {
                    // Refresh open pages at midnight IST and on return from a suspended tab.
                    const refresh = () => {
                        this.serviceYears = shadeServiceYears();
                        const day = 86400000;
                        clearTimeout(this.serviceTimer);
                        this.serviceTimer = setTimeout(refresh, day - ((Date.now() + 330 * 60000) % day) + 50);
                    };
                    this.refreshServiceYears = refresh;
                    window.addEventListener('pageshow', refresh);
                    refresh();
                },
                destroy() {
                    clearTimeout(this.serviceTimer);
                    window.removeEventListener('pageshow', this.refreshServiceYears);
                },
                mobileMenuOpen: false,
                modalOpen: false,
                modalDialysisOpen: false,
                requestCategory: 'dialysis',
                diagTab: 'all',
                sqft: 1,
                donationPreset: 1000,
                toast: { show: false, message: '' },

                toggleLanguage() {
                    this.lang = this.lang === 'en' ? 'ml' : 'en'; shadeSetLanguage(this.lang);
                },

                openModal(type, cat = 'dialysis') {
                    if (type === 'request') {
                        this.requestCategory = cat;
                        this.modalOpen = true;
                    } else if (type === 'dialysis_info') {
                        this.modalDialysisOpen = true;
                    }
                },

                copyText(text, label) {
                    const el = document.createElement('textarea');
                    el.value = text;
                    document.body.appendChild(el);
                    el.select();
                    document.execCommand('copy');
                    document.body.removeChild(el);

                    this.showToast(label + ' copied to clipboard!');
                },

                showToast(msg) {
                    this.toast.message = msg;
                    this.toast.show = true;
                    setTimeout(() => { this.toast.show = false; }, 3000);
                },

                submitForm() {
                    this.modalOpen = false;
                    this.showToast('Demo only: request not sent. Please contact SHADE directly.');
                },

                // Bilingual Text Translations (English / Malayalam)
                translations: {
                    // Navigation
                    nav_about: { en: 'About SHADE', ml: 'ഷെയ്‌ഡിനെ അറിയാം' },
                    nav_services: { en: 'Ongoing Services', ml: 'സേവനങ്ങൾ' },
                    nav_dialysis: { en: 'Shade Pookoya Thangal Dialysis Center', ml: 'ഷെയ്ഡ് പൂക്കോയ തങ്ങൾ ഡയാലിസിസ് സെന്റർ' },
                    nav_diagnostics: { en: 'Diagnostic Wing', ml: 'രോഗനിർണ്ണയ ഉപകരണങ്ങൾ' },
                    nav_future: { en: 'Future Vision', ml: 'ഭാവി പദ്ധതി' },
                    cta_request: { en: 'Request Assistance', ml: 'സേവനം ആവശ്യപ്പെടാം' },
                    cta_donate: { en: 'Support & Donate', ml: 'സഹായിക്കാം' },

                    // Hero
                    hero_badge: { en: '{years}+ Years of Humanitarian Service in Malappuram', ml: 'നിരാലംബർക്ക് തണലായി {years}+ വർഷം' },
                    hero_title1: { en: 'Where Hope Begins,', ml: 'പ്രതീക്ഷ തുടങ്ങുന്നിടത്ത്,' },
                    hero_title2: { en: 'Healing Follows.', ml: 'സാന്ത്വനം വിരിയുന്നു.' },
                    hero_desc: { 
                        en: 'Behind every dialysis session is a life, a family and a hope for tomorrow. At SHADE, approximately 40 patients receive free dialysis at our Kadappadi centre, finding care, comfort and dignity in their journey. Our dream is to extend this circle of care through a modern diagnostic and laboratory wing, bringing essential medical tests closer to those who need them most.',
                        ml: 'ഓരോ ഡയാലിസിസ് ചികിത്സയ്ക്കു പിന്നിലും ഒരു ജീവിതവും കുടുംബവും നാളെയെക്കുറിച്ചുള്ള പ്രതീക്ഷയുമുണ്ട്. കടപ്പാടിയിലെ ഷെയ്‌ഡ് കേന്ദ്രത്തിൽ ഏകദേശം 40 രോഗികൾക്ക് സൗജന്യ ഡയാലിസിസ് ലഭിക്കുന്നു; അവരുടെ യാത്രയിൽ പരിചരണവും ആശ്വാസവും അന്തസ്സും ഉറപ്പാക്കുകയാണ് ഞങ്ങളുടെ ലക്ഷ്യം. ആധുനിക രോഗനിർണയ, ലബോറട്ടറി വിഭാഗത്തിലൂടെ ഈ പരിചരണം കൂടുതൽ വിപുലമാക്കി, അവശ്യ പരിശോധനകൾ ഏറ്റവും ആവശ്യമുള്ളവരുടെ അടുത്തെത്തിക്കുകയാണ് ഞങ്ങളുടെ സ്വപ്നം.'
                    },
                    badge_beds: { en: 'Dialysis Machines', ml: 'ഡയാലിസിസ് മെഷീനുകൾ' },
                    badge_ambulance: { en: 'Free Emergency Ambulance', ml: 'സൗജന്യ ആംബുലൻസ്' },
                    badge_years: { en: 'Years of Service', ml: 'വർഷങ്ങളുടെ ജീവകാരുണ്യം' },
                    btn_support: { en: 'Support & Donate Now', ml: 'പ്രവർത്തനങ്ങളെ സഹായിക്കാം' },
                    btn_assistance: { en: 'Request Patient Support', ml: 'സേവനങ്ങൾക്ക് ബന്ധപ്പെടുക' },
                    hero_card_sub: { en: 'Vallikkunnu Constituency 1st Free Dialysis Center', ml: 'വള്ളിക്കുന്ന് മണ്ഡലത്തിലെ ആദ്യത്തെ സൗജന്യ ഡയാലിസിസ് കേന്ദ്രം' },
                    hero_card_title: { en: 'Shade Pookoya Thangal Dialysis Center', ml: 'ഷെയ്ഡ് പൂക്കോയ തങ്ങൾ ഡയാലിസിസ് സെന്റർ' },
                    hero_point1: { en: 'Providing free dialysis to approximately 40 patients through 13 dialysis machines.', ml: '13 ഡയാലിസിസ് മെഷീനുകളിലൂടെ ഏകദേശം 40 രോഗികൾക്ക് സൗജന്യ ഡയാലിസിസ് നൽകുന്നു.' },
                    hero_point2: { en: '8,000 Sq.Ft 2-story building on 31 cents land', ml: '8000 സ്‌ക്വയർ ഫീറ്റ് ഇരുനില കെട്ടിടം (31 സെന്റ് ഭൂമി)' },
                    hero_point3: { en: 'Free Alto car pick-up & drop for kidney patients', ml: 'രോഗികൾക്കായി പ്രത്യേക വാഹന സൗകര്യം (Alto)' },
                    hero_learn_more: { en: 'View Dialysis Center Details', ml: 'ഡയാലിസിസ് സെന്റർ വിവരങ്ങൾ' },

                    // Metrics
                    metric_years: { en: 'Humanitarian Service Since 2013', ml: 'ജീവകാരുണ്യ രംഗത്ത്' },
                    metric_beds: { en: 'Equipped Dialysis Units', ml: 'ഡയാലിസിസ് ബെഡുകൾ' },
                    metric_facility: { en: 'Karunya Bhavan Complex', ml: 'വിസ്തീർണ്ണമുള്ള കെട്ടിടം' },
                    metric_free: { en: 'Free Treatment to Needy', ml: 'സൗജന്യ സേവനങ്ങൾ' },

                    // About
                    about_sub: { en: 'Our Journey & Vision', ml: 'ഷെയ്‌ഡിനെ കൂടുതൽ അറിയാം' },
                    about_title: { en: 'Empowering Communities with Compassion', ml: 'സാമൂഹിക പുരോഗതിയും ആശ്വാസവും' },
                    history_heading: { en: 'Founded in Memory of Sayyid Muhammedali Shihab Thangal', ml: 'സയ്യിദ് മുഹമ്മദലി ശിഹാബ് തങ്ങളുടെ നാമധേയത്തിൽ' },
                    history_p1: {
                        en: 'Established on September 10, 2013 at Kadappadi, Peruvallur (Malappuram Dt), SHADE Charity Cell was formed to ensure better living standards and healthcare access for marginalized sections of society.',
                        ml: '2013 സെപ്റ്റംബർ 10-ന് മലപ്പുറം ജില്ലയിലെ വള്ളിക്കുന്ന് നിയോജക മണ്ഡലത്തിൽ പെരുവള്ളൂർ കാടപ്പടി ആസ്ഥാനമായി സ്ഥാപിതമായ ചാരിറ്റി ഓർഗനൈസേഷനാണ് ഷെയ്‌ഡ് ചാരിറ്റി സെൽ.'
                    },
                    history_p2: {
                        en: 'Over the past {years} years, SHADE has launched free 24/7 ambulance services, dedicated dialysis transport, healthcare equipment banks, blood donation networks, and completed an 8,000 sq.ft building hosting Vallikkunnu’s first free dialysis center.',
                        ml: 'ഷെയ്‌ഡ് സ്ഥാപിതമായി {years} വർഷങ്ങൾ പിന്നിടുമ്പോൾ അനേകം ജീവകാരുണ്യ പ്രവർത്തനങ്ങൾ സാധ്യമാക്കി. 2015ൽ ആരംഭിച്ച സൗജന്യ ആംബുലൻസ് സർവീസും, കിഡ്നി രോഗികൾക്കുള്ള വാഹന സൗകര്യവും, പൂക്കോയ തങ്ങൾ സൗജന്യ ഡയാലിസിസ് സെന്ററും ഇതിൽ പ്രമുഖമാണ്.'
                    },
                    legacy_title: { en: 'Values of Empathy & Self-Reliance', ml: 'കാരുണ്യത്തിന്റെ വഴികാട്ടി' },
                    legacy_desc: {
                        en: '"Extending timely medical support, uplifting education, and standing by the underprivileged with dignity and compassion."',
                        ml: '"സമൂഹത്തിലെ പിന്നോക്ക ജനവിഭാഗത്തെ ചേർത്തുപിടിച്ച് മെച്ചപ്പെട്ട ജീവിതം ഉറപ്പുവരുത്തുക എന്ന ലക്ഷ്യം."'
                    },
                    established_lbl: { en: 'Established Date', ml: 'ആരംഭിച്ചത്' },
                    location_lbl: { en: 'Headquarters', ml: 'ആസ്ഥാനം' },
                    chairman_name: { en: 'Sayyid Munavvarali Shihab Thangal', ml: 'സയ്യിദ് മുനവ്വറലി ശിഹാബ് തങ്ങൾ' },
                    chairman_role: { en: 'Chairman, SHADE Charity Cell', ml: 'ചെയർമാൻ, ഷെയ്‌ഡ് ചാരിറ്റി സെൽ' },
                    chairman_quote: {
                        en: '"My revered father’s vision lives through SHADE. We have completed the 10-bed Shade Pookoya Thangal Dialysis Center. As managing a dialysis center requires continuous funding, we are planning a commercial complex to generate permanent recurring revenue for uninterrupted free operations."',
                        ml: '"എന്റെ വന്ദ്യ പിതാവിൻ്റെ നാമധേയത്തിൽ പ്രവർത്തിക്കുന്ന ചാരിറ്റിയാണ് ഷെയ്‌ഡ്. മർഹൂം പൂക്കോയ തങ്ങളുടെ നാമധേയത്തിൽ വള്ളിക്കുന്ന് മണ്ഡലത്തിലെ ആദ്യ സൗജന്യ ഡയാലിസിസ് കേന്ദ്രം ഇവിടെ സജ്ജമായിരിക്കുകയാണ്. ഇതിന്റെ സ്ഥിരമായ നടത്തിപ്പിനായി ഒരു ഷോപ്പിംഗ് കോംപ്ലക്സ് കൂടി നിർമ്മിക്കാൻ നമ്മൾ പദ്ധതിയിടുന്നു. നിങ്ങളുടെ പ്രാർത്ഥനയും സഹായവും അഭ്യർത്ഥിക്കുന്നു."'
                    },

                    // Services
                    services_sub: { en: 'What We Do', ml: 'പ്രധാന സേവനങ്ങൾ' },
                    services_title: { en: 'Ongoing Projects & Healthcare Services', ml: 'ജനക്ഷേമ പദ്ധതികൾ' },
                    services_desc: { en: 'Direct, free, and accessible support systems serving thousands across Malappuram.', ml: 'അനേകായിരം മനുഷ്യർക്ക് തണൽ വിരിച്ച് ഷെയ്‌ഡ് കർമ്മ വീഥിയിൽ മുന്നേറുന്നു.' },
                    srv1_title: { en: 'Shade Pookoya Thangal Dialysis Center', ml: 'ഷെയ്ഡ് പൂക്കോയ തങ്ങൾ ഡയാലിസിസ് സെന്റർ' },
                    srv1_desc: { en: 'Free dialysis for eligible patients at Karunya Bhavan, Kadappadi.', ml: 'കടപ്പാടി കാരുണ്യ ഭവനിൽ അർഹരായ രോഗികൾക്ക് സൗജന്യ ഡയാലിസിസ്.' },
                    srv2_title: { en: '24/7 Free Ambulance Service', ml: '24 മണിക്കൂർ സൗജന്യ ആംബുലൻസ്' },
                    srv2_desc: { en: 'Emergency ambulance operating 24 hours in Peruvallur Panchayat since 2015 for free transport of patients in critical need.', ml: 'അത്യാഹിത ഘട്ടങ്ങളിൽ പെരുവള്ളൂർ പഞ്ചായത്തിൽ 2015 മുതൽ പ്രവർത്തിക്കുന്ന സൗജന്യ ആംബുലൻസ് സർവീസ്.' },
                    srv3_title: { en: 'Alto Dialysis Patient Transport', ml: 'ഡയാലിസിസ് രോഗികൾക്ക് വാഹന സൗകര്യം' },
                    srv3_desc: { en: 'Dedicated Alto car for picking up kidney patients from home to the dialysis center and safely returning them.', ml: 'ഡയാലിസിസ് രോഗികളെ വീട്ടിൽ നിന്ന് സെന്ററിലേക്കും തിരിച്ച് വീട്ടിലേക്കും എത്തിക്കുന്നതിനുള്ള പ്രത്യേക വാഹനം.' },
                    srv4_title: { en: 'Medical Equipment Bank', ml: 'മെഡിക്കൽ ഉപകരണ ബാങ്ക്' },
                    srv4_desc: { en: 'Free availability of wheelchairs, walkers, air beds, water beds, and oxygen cylinders for bedridden and disabled patients.', ml: 'കിടപ്പു രോഗികൾക്കും വയോജനങ്ങൾക്കുമായി വീൽചെയർ, വാക്കർ, എയർ ബെഡ്, വാട്ടർ ബെഡ്, ഓക്സിജൻ സൗജന്യമായി ലഭ്യമാക്കുന്നു.' },
                    srv5_title: { en: 'Blood Donation Support', ml: 'ഷെയ്‌ഡ് ബ്ലഡ് ഡൊണേഷൻ സപ്പോർട്ട്' },
                    srv5_desc: { en: 'Maintains an active emergency blood donor directory and volunteer network to provide instant blood matching.', ml: 'അത്യാഹിത ഘട്ടങ്ങളിൽ രക്തം നൽകാൻ സന്നദ്ധരായ വളണ്ടിയർമാരും ബ്ലഡ് ഗ്രൂപ്പ് ഡയറക്ടറിയും സജ്ജമാണ്.' },
                    srv6_title: { en: 'Education & Housing Aid', ml: 'വിദ്യാഭ്യാസ, തൊഴിൽ സഹായങ്ങൾ' },
                    srv6_desc: { en: 'Financial aid and rehabilitation programs for vulnerable families, students, and livelihoods in the region.', ml: 'പിന്നോക്ക ജനവിഭാഗത്തിന്റെ വിദ്യാഭ്യാസ, തൊഴിൽ, ഭവന പുരോഗതിക്കുള്ള വികസന പദ്ധതികൾ.' },
                    srv_btn: { en: 'Request Service', ml: 'സേവനത്തിനായി ബന്ധപ്പെടാം' },

                    // Diagnostics
                    diag_sub: { en: 'Planned healthcare development', ml: 'ആസൂത്രണം ചെയ്യുന്ന ആരോഗ്യ പദ്ധതി' },
                    diag_title: { en: 'Proposed Diagnostic & Laboratory Wing', ml: 'നിർദ്ദേശിക്കുന്ന ലബോറട്ടറി & ഇമേജിംഗ് വിഭാഗം' },
                    diag_desc: { en: 'The brochure outlines a planned diagnostic and imaging facility, including laboratory, X-ray, ultrasound, CT, MRI and cardiac testing equipment. These are presented as proposed facilities, not as a confirmation that every service is currently operational.', ml: 'ബ്രോഷറിൽ നിർദ്ദേശിച്ചിരിക്കുന്ന ലബോറട്ടറി, എക്സ്-റേ, അൾട്രാസൗണ്ട്, CT, MRI, ഹൃദയ പരിശോധനാ സംവിധാനങ്ങളാണ് ഇവിടെ കാണിക്കുന്നത്. ഇവ ആസൂത്രണത്തിലുള്ള സൗകര്യങ്ങളാണ്; നിലവിൽ എല്ലാം പ്രവർത്തിക്കുന്നുവെന്ന സ്ഥിരീകരണമല്ല.' },
                    tab_all: { en: 'All Systems', ml: 'എല്ലാ ഉപകരണങ്ങളും' },
                    tab_lab: { en: 'Laboratory Systems', ml: 'ലബോറട്ടറി' },
                    tab_imaging: { en: 'Imaging & Scans', ml: 'ഇമേജിംഗ് / സ്കാനിംഗ്' },
                    tab_cardiac: { en: 'Cardiac Tests', ml: 'ഹൃദയ പരിശോധന' },
                    cat_lab: { en: 'Lab Equipment', ml: 'ലബോറട്ടറി' },
                    cat_imaging: { en: 'Medical Imaging', ml: 'ഇമേജിംഗ്' },
                    cat_cardiac: { en: 'Cardiac Diagnostics', ml: 'ഹൃദയ പരിശോധന' },

                    eq1_name: { en: 'Blood Analyzer', ml: 'ബ്ലഡ് അനലൈസർ' },
                    eq1_desc: { en: 'Analyzes RBC, WBC count, Hemoglobin, and Platelet levels to identify early signs of blood disorders.', ml: 'രക്തത്തിലെ ചുവന്ന-വെള്ള രക്താണുക്കളുടെ എണ്ണം, ഹീമോഗ്ലോബിൻ, പ്ലേറ്റ്ലെറ്റ് ലെവൽ പരിശോധിക്കാൻ ഉപയോഗിക്കുന്നു.' },
                    eq2_name: { en: 'Digital Biochemistry Analyzer', ml: 'ഡിജിറ്റൽ ബയോകെമിസ്ട്രി അനലൈസർ' },
                    eq2_desc: { en: 'High precision testing for Glucose, Uric Acid, Cholesterol, LFT (Liver Function), and KFT (Kidney Function).', ml: 'രക്തത്തിലെ ഷുഗർ, കൊളസ്ട്രോൾ, ലിവർ ഫങ്ഷൻ (LFT), കിഡ്നി ഫങ്ഷൻ (KFT) എന്നിവ ഉയർന്ന കൃത്യതയിൽ പരിശോധിക്കുന്നു.' },
                    eq3_name: { en: 'Electrolyte Analyzer', ml: 'ഇലക്ട്രോലൈറ്റ് അനലൈസർ' },
                    eq3_desc: { en: 'Measures Sodium, Potassium, Chloride, Calcium, and Bicarbonate levels to detect dehydration and kidney diseases.', ml: 'സോഡിയം, പോട്ടാസ്യം, ക്ലോറൈഡ്, കാൽസ്യം എന്നിവ അളക്കാനും കിഡ്നി, ഡിഹൈഡ്രേഷൻ പ്രശ്നങ്ങൾ കണ്ടെത്താനും സഹായിക്കുന്നു.' },
                    eq4_name: { en: 'Urine Analyzer', ml: 'യൂറിൻ അനലൈസർ' },
                    eq4_desc: { en: 'Screens for Diabetes, Kidney conditions, UTI infections, Glucose, Protein, and pH levels.', ml: 'മൂത്രത്തിലെ രാസഘടകങ്ങൾ പരിശോധിച്ച് ഡയബിറ്റിസ്, കിഡ്നി രോഗം, UTI ഇൻഫെക്ഷൻ എന്നിവ കണ്ടെത്തുന്നു.' },
                    eq5_name: { en: 'Digital X-Ray Unit', ml: 'ഡിജിറ്റൽ എക്സ്-റേ യൂണിറ്റ്' },
                    eq5_desc: { en: 'Rapid detection of bone fractures, dislocations, Pneumonia, and TB chest infections.', ml: 'അസ്ഥികളിലെ പൊട്ടലുകൾ, സ്ഥാനം മാറൽ, ന്യൂമോണിയ, ടിബി തുടങ്ങിയവ വേഗത്തിൽ കണ്ടെത്തുന്നു.' },
                    eq6_name: { en: 'Ultrasound Scanning (USG)', ml: 'അൾട്രാസൗണ്ട് സ്കാനിംഗ് (USG)' },
                    eq6_desc: { en: 'Radiation-free imaging for liver, kidney, gallbladder stones, fetal health, and thyroid evaluation.', ml: 'കരൾ, കിഡ്നി, ഗാൾബ്ലാഡർ, പിത്തക്കല്ല്, ഗർഭസ്ഥ ശിശു പരിശോധന എന്നിവയ്ക്കുള്ള radiation-free imaging.' },
                    eq7_name: { en: 'CT Scan (Computed Tomography)', ml: 'CT SCAN (കമ്പ്യൂട്ടഡ് ടോമോഗ്രഫി)' },
                    eq7_desc: { en: 'Provides cross-sectional 3D images of brain, trauma injuries, tumors, and internal bleeding.', ml: 'തലച്ചോറിലെ അപകടങ്ങൾ, ട്യൂമറുകൾ, ഇൻറേണൽ bleeding എന്നിവ കൃത്യമായി തിരിച്ചറിയാനുള്ള cross-sectional ചിത്രങ്ങൾ.' },
                    eq8_name: { en: 'MRI Scan (3D Imaging)', ml: 'MRI SCAN (മാഗ്നറ്റിക് റെസൊണൻസ്)' },
                    eq8_desc: { en: 'High-field magnetic scanning for brain, spine, nervous system, joint, and muscle diagnostics.', ml: 'തലച്ചോറ്, നട്ടെല്ല്, നാഡീ വ്യവസ്ഥ, സന്ധികൾ എന്നിവയിലെ രോഗാവസ്ഥകൾ കണ്ടെത്താനുള്ള അത്യാധുനിക സംവിധാനം.' },
                    eq9_name: { en: 'Cardiac Suite (ECG, Echo, TMT)', ml: 'ഹൃദയ പരിശോധനകൾ (ECG, Echo, TMT)' },
                    eq9_desc: { en: 'ECG, Echocardiogram, and Treadmill Test (TMT) for detecting early heart conditions and blood flow issues.', ml: 'ഹൃദയത്തിന്റെ പ്രവർത്തനം, വാൽവ് ചലനം, TMT വ്യായാമ പരിശോധന എന്നിവ ഉൾപ്പെടുന്ന ഹൃദ്രോഗ നിർണ്ണയ സംവിധാനം.' },

                    // Future Vision
                    future_tag: { en: 'Self-Sustaining Commercial Project', ml: 'നാളേക്കായി നമുക്ക് കരുതിവെക്കാം' },
                    future_title1: { en: 'Building Permanent Revenue for', ml: 'സൗജന്യ ഡയാലിസിസ് സെന്ററിന്റെ' },
                    future_title2: { en: 'Free Dialysis Operations', ml: 'ശാശ്വതമായ നടത്തിപ്പിനായി ഒരു കെട്ടിട സമുച്ചയം' },
                    future_desc: {
                        en: 'Running a free dialysis center requires recurring funding. SHADE proposes a commercial shopping complex to generate rental income for free dialysis care.',
                        ml: 'സൗജന്യ ഡയാലിസിസ് തുടരാൻ സ്ഥിര വരുമാനം ആവശ്യമാണ്. വാടക വരുമാനത്തിലൂടെ സൗജന്യ ഡയാലിസിസ് നടത്തുന്നതിനായി ഒരു വാണിജ്യ സമുച്ചയം നിർമ്മിക്കാൻ SHADE പദ്ധതിയിടുന്നു.'
                    },
                    calc_title: { en: 'Sponsor Building Construction (Square-Foot Drive)', ml: 'കെട്ടിട നിർമ്മാണത്തിലേക്ക് സ്ക്വയർ ഫീറ്റ് സ്പോൺസർഷിപ്പ്' },
                    calc_label: { en: 'Number of Sq.Ft to Sponsor:', ml: 'സ്പോൺസർ ചെയ്യുന്ന Sq.Ft:' },
                    calc_total: { en: 'Total Sponsorship Amount:', ml: 'ആകെ സംഭാവന തുക:' },
                    calc_btn: { en: 'Sponsor Building Square Feet Now', ml: 'ഇപ്പോൾ സ്പോൺസർ ചെയ്യാം' },
                    future_render_caption: { en: 'Proposed SHADE Commercial Shopping Complex at Kadappadi Property', ml: 'കാടപ്പടിയിൽ നിർമ്മിക്കാൻ ഉദ്ദേശിക്കുന്ന കെട്ടിട സമുച്ചയത്തിന്റെ പ്ലാൻ' },

                    // Donation
                    donate_sub: { en: 'Transparent Support Portal', ml: 'പങ്കാളികളാവാം' },
                    donate_title: { en: 'Empower Free Healthcare & Save Lives', ml: 'നിങ്ങളുടെ സംഭാവന ഡയാലിസിസ് രോഗികൾക്ക് ജീവനേകും' },
                    donate_desc: { en: 'Every rupee directly sustains free dialysis beds, oxygen cylinders, and emergency ambulance operations.', ml: 'നിങ്ങളുടെ സഹായം നിർധനരായ രോഗികൾക്ക് വലിയൊരു ആശ്വാസമായി മാറും.' },
                    tier_heading: { en: 'Select Sponsorship Tier', ml: 'സ്പോൺസർഷിപ്പ് തിരഞ്ഞെടുക്കുക' },
                    tier1_label: { en: '1 Dialysis Session', ml: '1 ഡയാലിസിസ് സെഷൻ' },
                    tier2_label: { en: '1 Sq.Ft Building Fund', ml: '1 Sq.Ft കെട്ടിട ഫണ്ട്' },
                    tier3_label: { en: 'Equipment Support', ml: 'മെഡിക്കൽ ഉപകരണ സഹായം' },
                    tier4_label: { en: 'Monthly Patient Care', ml: 'ഒരു മാസത്തെ രോഗീപരിചരണം' },
                    tier5_label: { en: '10 Sq.Ft Building Sponsor', ml: '10 Sq.Ft ബിൽഡിംഗ് ഫണ്ട്' },
                    tier_custom: { en: 'Custom Support', ml: 'ഇഷ്ടമുള്ള തുക' },
                    tier_any: { en: 'Any Amount', ml: 'തുക നൽകാം' },
                    upi_inst: { en: 'Scan QR code using GPay, PhonePe, Paytm, or any UPI app, or copy GPay Number.', ml: 'GPay, PhonePe, Paytm വഴി QR സ്കാൻ ചെയ്തോ 9846217070 എന്ന നമ്പറിലോ പണം അയക്കാം.' },
                    bank_official: { en: 'Official Trust Bank Account', ml: 'ഔദ്യോഗിക ബാങ്ക് അക്കൗണ്ട്' },

                    // Footer & Modals
                    footer_about: {
                        en: 'Shihab Thangal Alliance for Development and Empowerment (SHADE) Charity Cell, Kadappadi. Registered Charitable Trust No: 697/14.',
                        ml: 'ശിഹാബ് തങ്ങൾ അലയൻസ് ഫോർ ഡെവലപ്മെന്റ് ആൻഡ് എംപവർമെന്റ് ചാരിറ്റി സെൽ, കാടപ്പടി, പെരുവള്ളൂർ (പി.ഒ), മലപ്പുറം.'
                    },
                    footer_nav: { en: 'Quick Navigation', ml: 'പ്രധാന ലിങ്കുകൾ' },
                    footer_contact: { en: 'Contact & Registered Address', ml: 'വിലാസം & ബന്ധപ്പെടുക' },
                    dialysis_modal_sub: { en: 'Shihab Thangal Karunya Bhavan', ml: 'ശിഹാബ് തങ്ങൾ കാരുണ്യ ഭവൻ' },
                    dialysis_modal_title: { en: 'Shade Pookoya Thangal Dialysis Center', ml: 'ഷെയ്ഡ് പൂക്കോയ തങ്ങൾ ഡയാലിസിസ് സെന്റർ' },
                    dialysis_modal_p1: {
                        en: 'Kidney dialysis requires expensive and continuous medical procedures. Needy patients often struggle to afford weekly treatment. Providing free dialysis to approximately 40 patients through 13 dialysis machines.',
                        ml: 'കിഡ്നി രോഗികൾ അനുദിനം വർദ്ധിക്കുമ്പോൾ ഭീമമായ ചെലവാണ് ഡയാലിസിസിന് വരുന്നത്. ഈ സാഹചര്യത്തിലാണ് നിർധനരായ രോഗികൾക്കായി വള്ളിക്കുന്ന് മണ്ഡലത്തിൽ സൗജന്യ ഡയാലിസിസ് കേന്ദ്രം ആരംഭിക്കുന്നത്.'
                    },
                    dialysis_modal_p2: {
                        en: 'Equipped with state-of-the-art dialysis machines and expert healthcare staff, the facility ensures safety, dignity, and free transport for every registered patient.',
                        ml: '13 ഡയാലിസിസ് മെഷീനുകളിലൂടെ ഏകദേശം 40 രോഗികൾക്ക് സൗജന്യ ഡയാലിസിസ് നൽകുന്നു. ഡയാലിസിസ് രോഗികൾക്കായി പ്രത്യേക ആൾട്ടോ വാഹനം വഴി സൗജന്യ ട്രാൻസ്പോർട്ടേഷനും നൽകുന്നു.'
                    }
                },

                t(key) {
                    if (this.translations[key] && this.translations[key][this.lang]) {
                        return this.translations[key][this.lang].replace('{years}', this.serviceYears);
                    }
                    return '';
                }
            }
        }
    