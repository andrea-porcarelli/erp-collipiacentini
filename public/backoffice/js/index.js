import App from "./app.js?v=4";
import Login from "./login.js?v=4";

const init = () => {
    App.init();
    Login.init();
}

$(function () {
    init();
});
