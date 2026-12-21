'use strict';

(function () {
    function matches(text, expression) {
        return expression.test(text);
    }

    function isComputer(typeName) {
        return matches(typeName, /\b(pc|cpu|desktop|laptop|computer|workstation|notebook)\b/);
    }

    function isPrinter(typeName) {
        return matches(typeName, /\bprinter\b/);
    }

    function isMonitor(typeName) {
        return matches(typeName, /\bmonitor|display\b/);
    }

    function isPeripheral(typeName) {
        return matches(typeName, /\bkeyboard|mouse|scanner|peripheral\b/);
    }

    function isNetworkDevice(typeName) {
        return matches(typeName, /\bnetwork|router|switch|access point|wifi|wi-fi\b/);
    }

    function isPowerCategory(category) {
        return matches(category, /\bpower|ups|battery|uninterruptible\b/);
    }

    function isPeripheralCategory(category) {
        return matches(category, /\bprinter|peripheral|scanner|keyboard|mouse|display|monitor\b/);
    }

    function isNetworkCategory(category) {
        return matches(category, /\bnetwork|connectivity|wi-fi|wifi|lan|router|switch\b/);
    }

    function isSoftwareCategory(category) {
        return matches(category, /\bsoftware|application|email|account access|sign-in|login\b/);
    }

    function isGenericHardwareCategory(category) {
        return matches(category, /\bhardware|physical|device failure|component|damage\b/);
    }

    function appliesToDevice(problem, deviceTypeName) {
        const category = `${problem.problem_name || ''} ${problem.description || ''}`.toLowerCase();
        const typeName = String(deviceTypeName || '').toLowerCase();
        const computer = isComputer(typeName);
        const printer = isPrinter(typeName);
        const monitor = isMonitor(typeName);
        const peripheral = isPeripheral(typeName);
        const networkDevice = isNetworkDevice(typeName);

        if (isSoftwareCategory(category)) return computer;
        if (isPowerCategory(category)) return computer || printer || monitor || matches(typeName, /\bups|power backup\b/);
        if (isPeripheralCategory(category)) return computer || printer || monitor || peripheral;
        if (isNetworkCategory(category)) return computer || printer || networkDevice;
        if (isGenericHardwareCategory(category)) return true;

        return true;
    }

    window.SLRProblemCategoryFilter = {
        filter(problems, deviceTypeName) {
            return (Array.isArray(problems) ? problems : [])
                .filter((problem) => appliesToDevice(problem, deviceTypeName));
        },
    };
}());
