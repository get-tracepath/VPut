export const electric = value => /^(электро|электрокар|электромобиль|электричество|электроэнергия|ev|electric|bev)$/iu.test(String(value).trim());
