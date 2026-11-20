import globals from 'globals';
import hooks from 'eslint-plugin-react-hooks';
export default [{ignores:['dist/**','node_modules/**']},{files:['src/**/*.{js,jsx}'],plugins:{'react-hooks':hooks},languageOptions:{ecmaVersion:2022,sourceType:'module',parserOptions:{ecmaFeatures:{jsx:true}},globals:{...globals.browser}},rules:{'no-undef':'error','no-unreachable':'error','no-dupe-keys':'error','valid-typeof':'error'}}];
